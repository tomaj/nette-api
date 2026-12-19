<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Idempotency\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageException;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface;

/**
 * What RedisIdempotencyStorage sends to its client and how it reads the replies, without a Redis (issue #201).
 * The scripts themselves run against a real Redis in PredisIdempotencyStorageTest and PhpRedisIdempotencyStorageTest.
 */
final class RedisIdempotencyStorageTest extends TestCase
{
    /**
     * @return RedisClientInterface&object{calls: list<array{list<string>, list<string>}>}
     */
    private static function client(mixed $reply): RedisClientInterface
    {
        return new class ($reply) implements RedisClientInterface {
            /** @var list<array{list<string>, list<string>}> */
            public array $calls = [];

            public function __construct(private readonly mixed $reply)
            {
            }

            public function evaluate(string $script, array $keys, array $arguments): mixed
            {
                $this->calls[] = [$keys, $arguments];
                return $this->reply instanceof \Throwable ? throw $this->reply : $this->reply;
            }
        };
    }

    public function testEveryStepSendsOneKeyWithThePrefixAndTextArguments(): void
    {
        $client = self::client(1);
        $storage = new RedisIdempotencyStorage($client, 'app:');

        $this->assertNull($storage->acquire('key', 'fingerprint', 'token', 300));
        $storage->save('key', 'token', new StoredResponse(201, ['X-One' => ['1', '2']], 'body'), 86400);
        $storage->release('key', 'token');

        $this->assertSame([
            [['app:key'], ['fingerprint', 'token', '300']],
            [['app:key'], ['token', '201', '{"X-One":["1","2"]}', 'body', '86400']],
            [['app:key'], ['token']],
        ], $client->calls);

        $default = self::client(1);
        new RedisIdempotencyStorage($default)->acquire('key', 'fingerprint', 'token', 300);
        $this->assertSame([['nette-api:idempotency:key']], array_column($default->calls, 0));
    }

    public function testTheRepliesOfAcquireAreReadAsAHeldKeyARunningRequestOrAKeptResponse(): void
    {
        $this->assertNull(new RedisIdempotencyStorage(self::client(1))->acquire('key', 'fingerprint', 'token', 60));
        $this->assertEquals(
            new IdempotencyRecord('first'),
            new RedisIdempotencyStorage(self::client(['first']))->acquire('key', 'fingerprint', 'token', 60),
        );
        $this->assertEquals(
            new IdempotencyRecord('first', new StoredResponse(201, ['X-One' => ['1'], 'X-Two' => []], '')),
            new RedisIdempotencyStorage(self::client(['first', '201', '{"X-One":["1"],"X-Two":[]}', '']))->acquire('key', 'fingerprint', 'token', 60),
        );
        $this->assertEquals(
            new IdempotencyRecord('first', new StoredResponse(204, [], 'body')),
            new RedisIdempotencyStorage(self::client([3 => 'first', 5 => 204, 7 => '[]', 9 => 'body']))->acquire('key', 'fingerprint', 'token', 60),
            'a client may number the reply in its own way and return the status as a number',
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unexpectedReplies(): iterable
    {
        yield 'true instead of 1' => [true];
        yield 'the text 1' => ['1'];
        yield 'nothing' => [null];
        yield 'an empty list' => [[]];
        yield 'a fingerprint that is not text' => [[1]];
        yield 'a fingerprint that is not text, with a response' => [[1, '200', '{}', 'body']];
        yield 'no body' => [['first', '200', '{}']];
        yield 'a body that is not text' => [['first', '200', '{}', false]];
        yield 'a status that is not a number' => [['first', 'ok', '{}', 'body']];
        yield 'no status' => [['first', false, '{}', 'body']];
        yield 'headers that are not JSON' => [['first', '200', 'x', 'body']];
        yield 'headers that are not text' => [['first', '200', ['X-One' => ['1']], 'body']];
        yield 'headers that are not a map' => [['first', '200', '"text"', 'body']];
        yield 'a header that is not a list' => [['first', '200', '{"X-One":"1"}', 'body']];
        yield 'a header with named values' => [['first', '200', '{"X-One":{"a":"1"}}', 'body']];
        yield 'a header value that is not text' => [['first', '200', '{"X-One":["1",2]}', 'body']];
        yield 'more than a response' => [['first', '200']];
    }

    /**
     * A reply the scripts never give (a proxy, an own client that changes the replies) must not be read as a free key
     */
    #[DataProvider('unexpectedReplies')]
    public function testAnUnexpectedReplyIsAnErrorAndNotAFreeKey(mixed $reply): void
    {
        try {
            new RedisIdempotencyStorage(self::client($reply), 'app:')->acquire('key', 'fingerprint', 'token', 60);
            $this->fail('an error expected');
        } catch (IdempotencyStorageException $e) {
            $this->assertSame(
                "Redis returned an unexpected result for the idempotency key 'app:key': " . var_export($reply, true) . ". Check that the client returns the replies of EVAL unchanged, for example an own RedisClientInterface or a proxy in front of Redis, and that nothing else writes keys with the prefix 'app:'.",
                $e->getMessage(),
            );
        }
    }

    public function testAnErrorOfTheClientIsAStorageException(): void
    {
        $storage = new RedisIdempotencyStorage(self::client(new \RuntimeException('Connection refused')), 'app:');

        foreach (
            [
            'acquire' => static fn (): ?IdempotencyRecord => $storage->acquire('key', 'fingerprint', 'token', 60),
            'save' => static fn () => $storage->save('key', 'token', new StoredResponse(200, [], 'body'), 60),
            'release' => static fn () => $storage->release('key', 'token'),
            ] as $name => $operation
        ) {
            try {
                $operation();
                $this->fail($name . ': an error expected');
            } catch (IdempotencyStorageException $e) {
                $this->assertSame("The idempotency key 'app:key' cannot be read or written in Redis: Connection refused", $e->getMessage(), $name);
                $this->assertInstanceOf(\RuntimeException::class, $e->getPrevious());
                $this->assertSame(0, $e->getCode());
            }
        }
    }

    public function testAHeaderValueThatIsNotUtf8IsSentWithTheByteReplaced(): void
    {
        $client = self::client(1);
        new RedisIdempotencyStorage($client, 'app:')->save('key', 'token', new StoredResponse(200, ['X-Name' => ["caf\xe9"]], "body \xe9"), 60);

        $this->assertSame([[['app:key'], ['token', '200', '{"X-Name":["caf\ufffd"]}', "body \xe9", '60']]], $client->calls);
    }

    public function testAnObjectThatIsNotARedisClientIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('RedisIdempotencyStorage got stdClass, but it needs a Redis client: \Redis or \RedisCluster from the redis extension, Predis\ClientInterface from predis/predis, or your own Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface.');
        new RedisIdempotencyStorage(new \stdClass());
    }
}
