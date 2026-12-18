<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Application\IResponse;
use Nette\Http\Request;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Test\Error\LogDirectory;

/**
 * Issue #201 through ApiPresenter: a repeated request with an Idempotency-Key is authorized, counted by the rate limits
 * and logged like any other, only its handler does not run again. A request refused before the handler takes no key.
 */
final class IdempotencyThroughPresenterTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    protected function setUp(): void
    {
        $this->setUpLogDirectory();
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->tearDownLogDirectory();
    }

    /**
     * @param array<string, string> $get
     */
    private static function post(Pipeline $pipeline, ?string $key = 'key-1', array $get = ['n' => '5']): IResponse
    {
        $pipeline->httpRequest = new Request(
            new UrlScript('https://api.example.com/api/v1/payments/create?' . http_build_query($get), '/'),
            headers: $key === null ? [] : ['Idempotency-Key' => $key],
            method: 'POST',
        );
        return $pipeline->run('1', 'payments', 'create', $get, 'POST');
    }

    private function send(IResponse $response): string
    {
        ob_start();
        $response->send(new Request(new UrlScript('http://localhost/')), new HttpResponse());
        return (string) ob_get_clean();
    }

    public function testARepeatedRequestGoesThroughEveryStageButTheHandler(): void
    {
        $pipeline = new Pipeline(identity: 'tom', idempotency: new IdempotencyPolicy());
        $pipeline->presenter->setIdempotencyStorage(new InMemoryIdempotencyStorage());

        $first = self::post($pipeline);
        $firstEvents = $pipeline->events;
        $second = self::post($pipeline);

        $before = ['global 1 in', 'global 2 in', 'version 1 in', 'endpoint in', 'rate limit BeforeAuthorization', 'params', 'authorization', 'rate limit AfterAuthorization of tom'];
        $after = ['log 200', 'endpoint out 200', 'version 1 out 200', 'global 2 out 200', 'global 1 out 200'];
        $this->assertSame([...$before, 'handler', 'output', ...$after], $firstEvents);
        $this->assertSame([...$before, ...$after], $pipeline->events, 'the repeated request is authorized, counted and logged, its handler does not run');
        $this->assertSame(1, $pipeline->sends, 'the response of the handler was rendered once, to be kept');
        $this->assertSame('{"n":"5"}', $this->send($first));
        $this->assertInstanceOf(PsrApiResponse::class, $second);
        $this->assertSame(200, $second->getCode());
        $this->assertSame('{"n":"5"}', $this->send($second));
        $this->assertSame(1, $pipeline->sends);
    }

    /**
     * Nette sends headers with header(); in CLI they are only observable through xdebug_get_headers()
     */
    #[RequiresFunction('xdebug_get_headers')]
    public function testOnlyTheRepeatedRequestHasTheReplayedHeader(): void
    {
        $pipeline = new Pipeline(identity: 'tom', withMiddlewares: false, idempotency: new IdempotencyPolicy());
        $pipeline->presenter->setIdempotencyStorage(new InMemoryIdempotencyStorage());

        self::post($pipeline);
        $first = xdebug_get_headers();
        // without it the list would still hold the headers of the first response
        header_remove();
        self::post($pipeline);
        $second = xdebug_get_headers();

        $this->assertNotContains('Idempotent-Replayed: true', $first);
        $this->assertContains('Content-Type: application/json; charset=utf-8', $first);
        $this->assertContains('Idempotent-Replayed: true', $second);
        $this->assertContains('Content-Type: application/json; charset=utf-8', $second, 'the headers of the first response are sent again');
        $this->assertContains('Content-Length: 9', $second);
    }

    public function testWithoutMiddlewaresOfTheProjectOnlyARequestWithAKeyIsRenderedBeforeNetteSendsIt(): void
    {
        $pipeline = new Pipeline(identity: 'tom', withMiddlewares: false, idempotency: new IdempotencyPolicy());
        $pipeline->presenter->setIdempotencyStorage(new InMemoryIdempotencyStorage());

        $withoutKey = self::post($pipeline, null);
        $this->assertInstanceOf(JsonApiResponse::class, $withoutKey, 'without the header the endpoint answers as it does without a policy');
        $this->assertSame(0, $pipeline->sends);

        $withKey = self::post($pipeline);
        $this->assertInstanceOf(PsrApiResponse::class, $withKey);
        $this->assertSame(1, $pipeline->sends);
        $this->assertSame('{"n":"5"}', $this->send($withKey));
        $this->assertSame(1, $pipeline->sends, 'the kept response is sent, the response of the handler does not run again');
    }

    public function testTheStorageIsTheServiceOfTheContainerUnlessThePresenterIsGivenOne(): void
    {
        $pipeline = new Pipeline(identity: 'tom', idempotency: new IdempotencyPolicy());

        $this->assertSame(500, self::post($pipeline)->getCode(), 'an idempotent endpoint without a storage is refused');
        $this->assertNotContains('handler', $pipeline->events);
        $this->assertStringContainsString('there is no storage for the idempotency keys', $this->logged('exception'));

        $pipeline->idempotencyStorage = new InMemoryIdempotencyStorage();
        self::post($pipeline);
        $this->assertContains('handler', $pipeline->events);
        self::post($pipeline);
        $this->assertNotContains('handler', $pipeline->events, 'kept in the storage of the container');

        $own = new InMemoryIdempotencyStorage();
        $pipeline->presenter->setIdempotencyStorage($own);
        self::post($pipeline);
        $this->assertContains('handler', $pipeline->events, 'the storage given to the presenter is used, it does not know the key');
        self::post($pipeline);
        $this->assertNotContains('handler', $pipeline->events);
    }

    public function testAStorageGivenAsAClosureIsCreatedByTheFirstRequestWithAKey(): void
    {
        $pipeline = new Pipeline(identity: 'tom', idempotency: new IdempotencyPolicy());
        $created = 0;
        $storage = new InMemoryIdempotencyStorage();
        $pipeline->presenter->setIdempotencyStorage(static function () use (&$created, $storage): IdempotencyStorageInterface {
            $created++;
            return $storage;
        });

        self::post($pipeline, null);
        $pipeline->run();
        $this->assertSame(0, $created, 'a request without a key and an endpoint without a policy do not open the storage');

        self::post($pipeline);
        self::post($pipeline);
        $this->assertSame(2, $created);
        $this->assertNotContains('handler', $pipeline->events);
    }

    public function testARequestRefusedBeforeTheHandlerTakesNoKey(): void
    {
        $storage = new InMemoryIdempotencyStorage();
        $unauthorized = new Pipeline(authorized: false, identity: 'tom', idempotency: new IdempotencyPolicy());
        $unauthorized->presenter->setIdempotencyStorage($storage);
        $this->assertSame(401, self::post($unauthorized)->getCode());

        $pipeline = new Pipeline(identity: 'tom', idempotency: new IdempotencyPolicy());
        $pipeline->presenter->setIdempotencyStorage($storage);
        $this->assertSame(400, self::post($pipeline, get: [])->getCode(), 'the required param n is missing');
        $this->assertNotContains('handler', $pipeline->events);

        $this->assertSame(200, self::post($pipeline)->getCode(), 'the corrected request runs with the same key');
        $this->assertContains('handler', $pipeline->events);
        self::post($pipeline);
        $this->assertNotContains('handler', $pipeline->events, 'and only its response is kept');
    }
}
