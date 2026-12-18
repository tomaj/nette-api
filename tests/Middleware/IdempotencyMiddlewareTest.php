<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Error\ProblemDetailsErrorHandler;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageException;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\Middleware\IdempotencyMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\RateLimit\RateLimitResponse;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface as ApiResponse;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;
use Tomaj\NetteApi\Test\Idempotency\Storage\MovableClock;

/**
 * Issue #201: a retried POST or PATCH with the same Idempotency-Key gets the first response again instead of running twice.
 * 409 while the first request runs, 422 for another payload, 400 for a missing required key, a 5xx is not kept, and two
 * callers with the same key never get the response of each other.
 */
final class IdempotencyMiddlewareTest extends TestCase
{
    use LogDirectory;

    private const string URL = 'https://api.example.com/api/v1/payments/create';

    private InMemoryIdempotencyStorage $storage;

    private MovableClock $clock;

    private function storage(): InMemoryIdempotencyStorage
    {
        $this->clock ??= new MovableClock();
        return $this->storage ??= new InMemoryIdempotencyStorage($this->clock);
    }

    private function middleware(?ErrorHandlerInterface $errorHandler = null, ?\Closure $storage = null): IdempotencyMiddleware
    {
        return new IdempotencyMiddleware(
            $errorHandler ?? new DefaultErrorHandler(new StaticConfigurator(true)),
            $storage ?? $this->storage(...),
        );
    }

    private static function api(?IdempotencyPolicy $policy = new IdempotencyPolicy(), ApiAuthorizationInterface $authorization = new NoAuthorization(), string $method = 'POST'): Api
    {
        return new Api(new EndpointIdentifier($method, 1, 'payments', 'create'), new EchoHandler(), $authorization, idempotency: $policy);
    }

    /**
     * @param array<string, string> $headers
     */
    private static function request(
        ?Api $api = null,
        array $headers = ['Idempotency-Key' => 'key-1', 'Content-Type' => 'application/json'],
        string $body = '{"amount":10}',
        string $url = self::URL,
        string $method = 'POST',
        ?string $identity = null,
    ): ServerRequestInterface {
        $bridge = new HttpBridge(new Request(new UrlScript($url, '/'), [], [], [], $headers, $method));
        return new ServerRequest($method, $url, $headers, $body)
            ->withAttribute(HttpBridge::ATTRIBUTE, $bridge)
            ->withAttribute(RequestAttributes::API, $api ?? self::api())
            ->withAttribute(RequestAttributes::IDENTITY, $identity);
    }

    /**
     * A handler that counts its calls and answers what the test tells it to
     *
     * @param \Closure(ServerRequestInterface, int): ResponseInterface|null $respond
     * @return RequestHandlerInterface&object{calls: int}
     */
    private static function handler(?\Closure $respond = null): RequestHandlerInterface
    {
        $respond ??= static fn (ServerRequestInterface $request, int $call): ResponseInterface => new Response(201, ['Content-Type' => 'application/json', 'Location' => '/payments/' . $call], '{"payment":' . $call . '}');
        return new class ($respond) implements RequestHandlerInterface {
            public int $calls = 0;

            public function __construct(private readonly \Closure $respond)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->respond)($request, ++$this->calls);
            }
        };
    }

    /**
     * @return array{int, array<string, list<string>>, string}
     */
    private static function sent(ResponseInterface $response): array
    {
        return [$response->getStatusCode(), $response->getHeaders(), (string) $response->getBody()];
    }

    public function testARepeatedRequestGetsTheFirstResponseAndTheHandlerRunsOnce(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler();

        $first = $middleware->process(self::request(), $handler);
        $second = $middleware->process(self::request(), $handler);
        $third = $middleware->process(self::request(), $handler);

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/1']], '{"payment":1}'], self::sent($first), 'the first response is the one of the handler');
        $replayed = [201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/1'], 'Idempotent-Replayed' => ['true']], '{"payment":1}'];
        $this->assertSame($replayed, self::sent($second));
        $this->assertSame($replayed, self::sent($third));
        $this->assertSame(1, $handler->calls);
        $this->assertSame('Idempotency-Key', IdempotencyPolicy::HEADER);
        $this->assertSame('Idempotent-Replayed', IdempotencyPolicy::REPLAYED_HEADER);
    }

    public function testWhileTheFirstRequestRunsARepetitionGets409(): void
    {
        $middleware = $this->middleware();
        $concurrent = self::handler();
        $during = null;
        $handler = self::handler(static function (ServerRequestInterface $request, int $call) use ($middleware, $concurrent, &$during): ResponseInterface {
            // a second request with the same key arrives while the handler of the first one works
            $during = $middleware->process(self::request(), $concurrent);
            return new Response(201, [], 'created');
        });

        $first = $middleware->process(self::request(), $handler);

        $this->assertInstanceOf(ResponseInterface::class, $during);
        $this->assertSame(409, $during->getStatusCode());
        $this->assertSame('{"status":"error","message":"A request with this Idempotency-Key is still being processed."}', (string) $during->getBody());
        $this->assertSame([], $during->getHeader('Idempotent-Replayed'));
        $this->assertSame(0, $concurrent->calls, 'the second request does not run the handler');
        $this->assertSame([201, [], 'created'], self::sent($first));
        $this->assertSame(201, $middleware->process(self::request(), $concurrent)->getStatusCode(), 'after the first request finished its response is sent again');
        $this->assertSame(0, $concurrent->calls);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherPayloads(): iterable
    {
        yield 'another body' => ['body'];
        yield 'another query' => ['query'];
        yield 'another media type' => ['media type'];
        yield 'another form field' => ['form field'];
        yield 'a file' => ['file'];
    }

    #[DataProvider('otherPayloads')]
    public function testTheSameKeyWithAnotherPayloadGets422(string $change): void
    {
        $middleware = $this->middleware();
        $handler = self::handler();
        $middleware->process(self::request(), $handler);
        $changed = match ($change) {
            'body' => self::request(body: '{"amount":11}'),
            'query' => self::request(url: self::URL . '?currency=EUR'),
            'media type' => self::request(headers: ['Idempotency-Key' => 'key-1', 'Content-Type' => 'text/plain']),
            'form field' => self::request()->withParsedBody(['amount' => '10']),
            'file' => self::request()->withUploadedFiles(['receipt' => new UploadedFile(Stream::create('pdf'), 3, UPLOAD_ERR_OK, 'receipt.pdf')]),
        };

        $response = $middleware->process($changed, $handler);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('{"status":"error","message":"This Idempotency-Key was already used with a different request."}', (string) $response->getBody());
        $this->assertSame([], $response->getHeader('Idempotent-Replayed'));
        $this->assertSame(1, $handler->calls, 'the handler does not run for the other payload');
        $this->assertSame(201, $middleware->process(self::request(), $handler)->getStatusCode(), 'the first payload still gets its response');
    }

    public function testAnotherPayloadGets422AlsoWhileTheFirstRequestRuns(): void
    {
        $middleware = $this->middleware();
        $during = null;
        $handler = self::handler(static function () use ($middleware, &$during): ResponseInterface {
            $during = $middleware->process(self::request(body: '{"amount":11}'), self::handler());
            return new Response(201);
        });

        $middleware->process(self::request(), $handler);

        $this->assertSame(422, $during?->getStatusCode(), 'waiting would never give this request a response');
    }

    /**
     * A file is [content, name, upload error]
     *
     * @return iterable<string, array{array{mixed, array<mixed>}, array{mixed, array<mixed>}}>
     */
    public static function uploads(): iterable
    {
        yield 'the content of a file' => [[null, ['doc' => ['one', 'a.txt', UPLOAD_ERR_OK]]], [null, ['doc' => ['two', 'a.txt', UPLOAD_ERR_OK]]]];
        yield 'the name of a file' => [[null, ['doc' => ['one', 'a.txt', UPLOAD_ERR_OK]]], [null, ['doc' => ['one', 'b.txt', UPLOAD_ERR_OK]]]];
        yield 'the field of a file' => [[null, ['doc' => ['one', 'a.txt', UPLOAD_ERR_OK]]], [null, ['other' => ['one', 'a.txt', UPLOAD_ERR_OK]]]];
        yield 'a file among more files of a field' => [
            [null, ['docs' => [['one', 'a.txt', UPLOAD_ERR_OK], ['two', 'a.txt', UPLOAD_ERR_OK]]]],
            [null, ['docs' => [['one', 'a.txt', UPLOAD_ERR_OK], ['three', 'a.txt', UPLOAD_ERR_OK]]]],
        ];
        yield 'the first of more files of a field' => [
            [null, ['docs' => [['one', 'a.txt', UPLOAD_ERR_OK], ['two', 'a.txt', UPLOAD_ERR_OK]]]],
            [null, ['docs' => [['three', 'a.txt', UPLOAD_ERR_OK], ['two', 'a.txt', UPLOAD_ERR_OK]]]],
        ];
        yield 'a file in front of a nested field' => [
            [null, ['doc' => ['one', 'a.txt', UPLOAD_ERR_OK], 'more' => ['a' => ['two', 'a.txt', UPLOAD_ERR_OK]]]],
            [null, ['doc' => ['three', 'a.txt', UPLOAD_ERR_OK], 'more' => ['a' => ['two', 'a.txt', UPLOAD_ERR_OK]]]],
        ];
        yield 'the outer field of a nested file' => [[null, ['a' => ['x' => ['one', 'a.txt', UPLOAD_ERR_OK]]]], [null, ['b' => ['x' => ['one', 'a.txt', UPLOAD_ERR_OK]]]]];
        yield 'the order of the files of a field' => [
            [null, ['docs' => ['a' => ['one', 'a.txt', UPLOAD_ERR_OK], 'b' => ['two', 'a.txt', UPLOAD_ERR_OK]]]],
            [null, ['docs' => ['b' => ['one', 'a.txt', UPLOAD_ERR_OK], 'a' => ['two', 'a.txt', UPLOAD_ERR_OK]]]],
        ];
        yield 'why a file did not arrive' => [[null, ['doc' => ['', 'a.txt', UPLOAD_ERR_PARTIAL]]], [null, ['doc' => ['', 'a.txt', UPLOAD_ERR_NO_FILE]]]];
        yield 'a field moved between the form and the files' => [[['a' => 'x'], []], [null, ['a' => ['x', '', UPLOAD_ERR_OK]]]];
        yield 'a nested field and a flat one' => [[null, ['a' => ['b' => ['one', 'a.txt', UPLOAD_ERR_OK]]]], [null, ['a][b' => ['one', 'a.txt', UPLOAD_ERR_OK]]]];
    }

    /**
     * @param array<mixed> $files
     * @return array<mixed>
     */
    private static function files(array $files): array
    {
        return array_map(static function (array $file): UploadedFile|array {
            [$content, $name, $error] = [$file[0] ?? null, $file[1] ?? null, $file[2] ?? null];
            return is_string($content) && is_string($name) && is_int($error)
                ? new UploadedFile(Stream::create($content), strlen($content), $error, $name)
                : self::files($file);
        }, $files);
    }

    /**
     * @param array{mixed, array<mixed>} $first
     * @param array{mixed, array<mixed>} $second
     */
    #[DataProvider('uploads')]
    public function testUploadedFilesArePartOfThePayload(array $first, array $second): void
    {
        $middleware = $this->middleware();
        $handler = self::handler();
        $multipart = static fn (array $payload): ServerRequestInterface => self::request(headers: ['Idempotency-Key' => 'key-1', 'Content-Type' => 'multipart/form-data; boundary=x'], body: '')
            ->withParsedBody($payload[0])
            ->withUploadedFiles(self::files($payload[1]));

        $this->assertSame(201, $middleware->process($multipart($first), $handler)->getStatusCode());
        $this->assertSame(422, $middleware->process($multipart($second), $handler)->getStatusCode());
        $this->assertSame(['true'], $middleware->process($multipart($first), $handler)->getHeader('Idempotent-Replayed'), 'the same files are the same payload');
        $this->assertSame(1, $handler->calls);
    }

    public function testARetryWithANewMultipartBoundaryOrOtherHeadersIsTheSamePayload(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler();
        $request = static fn (array $headers): ServerRequestInterface => self::request(headers: ['Idempotency-Key' => 'key-1', ...$headers], body: '')
            ->withParsedBody(['amount' => '10'])
            ->withUploadedFiles(['doc' => new UploadedFile(Stream::create('one'), 3, UPLOAD_ERR_OK, 'a.txt')]);

        $middleware->process($request(['Content-Type' => 'multipart/form-data; boundary=first']), $handler);
        $retry = $middleware->process($request(['Content-Type' => ' Multipart/Form-Data ; boundary=second', 'User-Agent' => 'retry/2', 'X-Request-Id' => 'r-2']), $handler);

        $this->assertSame(['true'], $retry->getHeader('Idempotent-Replayed'));
        $this->assertSame(1, $handler->calls);
    }

    public function testARequiredKeyThatIsMissingGets400(): void
    {
        $api = self::api(new IdempotencyPolicy(required: true));
        $handler = self::handler();
        $created = 0;
        $middleware = $this->middleware(storage: function () use (&$created): IdempotencyStorageInterface {
            $created++;
            return $this->storage();
        });

        $response = $middleware->process(self::request($api, ['Content-Type' => 'application/json']), $handler);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('{"status":"error","message":"wrong input","detail":{"Idempotency-Key":["The Idempotency-Key header is required."]}}', (string) $response->getBody());
        $this->assertSame(0, $handler->calls);
        $this->assertSame(0, $created, 'the storage is not opened for a refused request');

        $this->assertSame(201, $middleware->process(self::request($api), $handler)->getStatusCode(), 'with the key the request runs');
        $this->assertSame(1, $created);
    }

    public function testAnOptionalKeyThatIsMissingRunsTheHandlerEveryTime(): void
    {
        $handler = self::handler();
        $middleware = $this->middleware(storage: fn (): never => $this->fail('the storage is not used without a key'));
        $request = self::request(headers: ['Content-Type' => 'application/json']);
        HttpBridge::of($request)->passThrough(true);

        $first = $middleware->process($request, $handler);
        $second = $middleware->process($request, $handler);

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/1']], '{"payment":1}'], self::sent($first));
        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/2']], '{"payment":2}'], self::sent($second));
        $this->assertSame('', (string) HttpBridge::of($request)->response(new JsonApiResponse(200, ['a' => 1]))->getBody(), 'the response is still left to Nette unrendered');
    }

    public function testAnEndpointWithoutAPolicyIgnoresTheHeader(): void
    {
        $handler = self::handler();
        $middleware = $this->middleware(storage: fn (): never => $this->fail('the storage is not used without a policy'));
        $request = self::request(self::api(null));

        $middleware->process($request, $handler);
        $second = $middleware->process($request, $handler);

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/2']], '{"payment":2}'], self::sent($second));
    }

    /**
     * A body in a media type the endpoint does not read (415) and params that cannot be read at all (500)
     */
    public function testARequestWhoseParamsCouldNotBeReadTakesNoKey(): void
    {
        $handler = self::handler(static fn (): ResponseInterface => new Response(415, [], 'unsupported media type'));
        $middleware = $this->middleware(storage: fn (): never => $this->fail('the handler of the endpoint does not run, there is no response to keep'));
        $request = self::request(self::api(new IdempotencyPolicy(required: true)), ['Content-Type' => 'text/csv'])
            ->withAttribute(RequestAttributes::PARAMS_INPUT, new \RuntimeException('the body is not JSON'));

        $this->assertSame([415, [], 'unsupported media type'], self::sent($middleware->process($request, $handler)));
        $this->assertSame([415, [], 'unsupported media type'], self::sent($middleware->process($request->withHeader('Idempotency-Key', 'key-1'), $handler)));
        $this->assertSame(2, $handler->calls);
    }

    public function testAnEmptyOrTooLongKeyGets400(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler();
        $this->assertSame(255, IdempotencyPolicy::MAX_KEY_LENGTH);

        foreach (['', str_repeat('k', 256)] as $key) {
            $response = $middleware->process(self::request(headers: ['Idempotency-Key' => $key]), $handler);
            $this->assertSame(400, $response->getStatusCode());
            $this->assertSame('{"status":"error","message":"wrong input","detail":{"Idempotency-Key":["The Idempotency-Key header must have 1 to 255 characters."]}}', (string) $response->getBody());
        }
        $this->assertSame(0, $handler->calls);

        $longest = self::request(headers: ['Idempotency-Key' => str_repeat('k', 255)]);
        $this->assertSame(201, $middleware->process($longest, $handler)->getStatusCode());
        $this->assertSame(['true'], $middleware->process($longest, $handler)->getHeader('Idempotent-Replayed'));
        $this->assertSame(201, $middleware->process(self::request(headers: ['Idempotency-Key' => '0']), $handler)->getStatusCode(), 'the key 0 is a key');
        $this->assertSame(2, $handler->calls);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function serverErrors(): iterable
    {
        yield '500' => [500];
        yield '503' => [503];
        yield '599' => [599];
    }

    #[DataProvider('serverErrors')]
    public function testAServerErrorIsNotKeptAndTheKeyIsFreeAgain(int $status): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (ServerRequestInterface $request, int $call): ResponseInterface => $call === 1 ? new Response($status, [], 'failed') : new Response(201, [], 'created'));

        $failed = $middleware->process(self::request(), $handler);
        $retried = $middleware->process(self::request(), $handler);
        $repeated = $middleware->process(self::request(), $handler);

        $this->assertSame([$status, [], 'failed'], self::sent($failed));
        $this->assertSame([201, [], 'created'], self::sent($retried), 'the retry runs the handler again');
        $this->assertSame([201, ['Idempotent-Replayed' => ['true']], 'created'], self::sent($repeated), 'and its response is kept');
        $this->assertSame(2, $handler->calls);
    }

    public function testAClientErrorOfTheHandlerIsKept(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (): ResponseInterface => new Response(499, [], 'refused'));

        $middleware->process(self::request(), $handler);
        $repeated = $middleware->process(self::request(), $handler);

        $this->assertSame([499, ['Idempotent-Replayed' => ['true']], 'refused'], self::sent($repeated), 'every status below 500 is an answer to the request');
        $this->assertSame(1, $handler->calls);
    }

    public function testAnExceptionOfTheHandlerFreesTheKey(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (ServerRequestInterface $request, int $call): ResponseInterface => $call === 1 ? throw new \RuntimeException('database down') : new Response(201, [], 'created'));

        try {
            $middleware->process(self::request(), $handler);
            $this->fail('the exception of the handler is not swallowed');
        } catch (\RuntimeException $e) {
            $this->assertSame('database down', $e->getMessage());
        }

        $this->assertSame([201, [], 'created'], self::sent($middleware->process(self::request(), $handler)));
        $this->assertSame(2, $handler->calls);
    }

    public function testAKeptResponseExpiresAfterTheTtlOfTheEndpoint(): void
    {
        $api = self::api(new IdempotencyPolicy(ttl: '10 seconds', lockTtl: 2));
        $middleware = $this->middleware();
        $handler = self::handler();

        $middleware->process(self::request($api), $handler);
        $this->clock->advance(9.9);
        $this->assertSame(['/payments/1'], $middleware->process(self::request($api), $handler)->getHeader('Location'), 'kept longer than the lock of 2 seconds');
        $this->clock->advance(0.1);
        $after = $middleware->process(self::request($api), $handler);

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/2']], '{"payment":2}'], self::sent($after), 'after the ttl the key is new and the handler runs');
        $this->assertSame(2, $handler->calls);
    }

    public function testARequestThatNeverFinishedHoldsTheKeyForTheLockTtlOfTheEndpoint(): void
    {
        $api = self::api(new IdempotencyPolicy(ttl: '1 hour', lockTtl: '30 seconds'));
        $middleware = $this->middleware();
        // the process of the first request was killed: the key is held and no response comes
        $this->storage()->acquire(hash('sha256', '6:public0:4:POST23:/api/v1/payments/create5:key-1'), hash('sha256', 'unknown'), 'token', 30);
        $handler = self::handler();

        $this->clock->advance(29.9);
        $this->assertSame(422, $middleware->process(self::request($api), $handler)->getStatusCode(), 'the key is still held, with the payload of the killed request');
        $this->clock->advance(0.1);
        $this->assertSame(201, $middleware->process(self::request($api), $handler)->getStatusCode());

        $killed = self::handler(function () use ($api, $middleware): ResponseInterface {
            $this->clock->advance(30.0);
            // the lock of this request expired while its handler worked, a retry took the key
            $this->assertSame(201, $middleware->process(self::request($api, ['Idempotency-Key' => 'key-2']), self::handler(static fn (): ResponseInterface => new Response(201, [], 'retry')))->getStatusCode());
            return new Response(201, [], 'late');
        });
        $this->assertSame('late', (string) $middleware->process(self::request($api, ['Idempotency-Key' => 'key-2']), $killed)->getBody());
        $this->assertSame('retry', (string) $middleware->process(self::request($api, ['Idempotency-Key' => 'key-2']), $handler)->getBody(), 'the late first request does not replace the response of the retry');
    }

    public function testTwoIdentitiesWithTheSameKeyNeverShareAResponse(): void
    {
        $api = self::api(authorization: new BearerTokenAuthorization(new StaticTokenRepository(['alice-token' => '*', 'bob-token' => '*']), new StaticIpDetector('127.0.0.1')));
        $middleware = $this->middleware();
        $handler = self::handler(static fn (ServerRequestInterface $request): ResponseInterface => new Response(201, [], 'the payment of ' . $request->getAttribute(RequestAttributes::IDENTITY)));

        $alice = $middleware->process(self::request($api, identity: 'alice-token'), $handler);
        $bob = $middleware->process(self::request($api, identity: 'bob-token'), $handler);
        $aliceAgain = $middleware->process(self::request($api, identity: 'alice-token'), $handler);
        $bobAgain = $middleware->process(self::request($api, identity: 'bob-token'), $handler);

        $this->assertSame([201, [], 'the payment of alice-token'], self::sent($alice));
        $this->assertSame([201, [], 'the payment of bob-token'], self::sent($bob), 'the same key and payload of another caller is a new request');
        $this->assertSame([201, ['Idempotent-Replayed' => ['true']], 'the payment of alice-token'], self::sent($aliceAgain));
        $this->assertSame([201, ['Idempotent-Replayed' => ['true']], 'the payment of bob-token'], self::sent($bobAgain));
        $this->assertSame(2, $handler->calls);
    }

    /**
     * A request is [identity (null on the endpoint without an authorization), method, path, key]
     *
     * @return iterable<string, array{array{?string, string, string, string}, array{?string, string, string, string}}>
     */
    public static function scopes(): iterable
    {
        yield 'another caller' => [['alice', 'POST', '/api/v1/payments/create', 'key-1'], ['bob', 'POST', '/api/v1/payments/create', 'key-1']];
        yield 'another method' => [['alice', 'POST', '/api/v1/payments/create', 'key-1'], ['alice', 'PATCH', '/api/v1/payments/create', 'key-1']];
        yield 'another path' => [['alice', 'POST', '/api/v1/payments/1', 'key-1'], ['alice', 'POST', '/api/v1/payments/2', 'key-1']];
        yield 'another key' => [['alice', 'POST', '/api/v1/payments/create', 'key-1'], ['alice', 'POST', '/api/v1/payments/create', 'key-2']];
        yield 'a key that only differs in its case' => [['alice', 'POST', '/api/v1/payments/create', 'Key-1'], ['alice', 'POST', '/api/v1/payments/create', 'key-1']];
        yield 'a caller named like the callers of an endpoint without an authorization' => [[null, 'POST', '/api/v1/payments/create', 'key-1'], ['public', 'POST', '/api/v1/payments/create', 'key-1']];
        yield 'a path and a key that give the same text together' => [['alice', 'POST', '/api/v1/payments/cre', 'ate'], ['alice', 'POST', '/api/v1/payments/creat', 'e']];
        yield 'a caller and a key that give the same text together' => [['alice4:POST23:/api/v1/payments/create5:key-1', 'POST', '/api/v1/payments/create', 'key-1'], ['alice', 'POST', '/api/v1/payments/create', 'key-1']];
    }

    /**
     * The plan of the release names the risk: a wrong key scope would hand one caller's kept response to another
     *
     * @param array{?string, string, string, string} $first
     * @param array{?string, string, string, string} $second
     */
    #[DataProvider('scopes')]
    public function testAKeyIsKeptUnderTheCallerTheMethodAndThePath(array $first, array $second): void
    {
        $private = self::api(authorization: new BearerTokenAuthorization(new StaticTokenRepository([]), new StaticIpDetector('127.0.0.1')));
        $public = self::api();
        $request = static fn (array $parts): ServerRequestInterface => self::request(
            $parts[0] === null ? $public : $private,
            ['Idempotency-Key' => $parts[3], 'Content-Type' => 'application/json'],
            url: 'https://api.example.com' . $parts[2],
            method: $parts[1],
            identity: $parts[0],
        );
        $middleware = $this->middleware();
        $handler = self::handler();

        $this->assertSame(['/payments/1'], $middleware->process($request($first), $handler)->getHeader('Location'));
        $other = $middleware->process($request($second), $handler);

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/2']], '{"payment":2}'], self::sent($other), 'the second request is not answered with the response of the first one');
        $this->assertSame(['true'], $middleware->process($request($first), $handler)->getHeader('Idempotent-Replayed'));
        $this->assertSame(2, $handler->calls);
    }

    /**
     * @return IdempotencyStorageInterface&object{calls: list<array<mixed>>}
     */
    private static function recordingStorage(): IdempotencyStorageInterface
    {
        return new class implements IdempotencyStorageInterface {
            /** @var list<array<mixed>> */
            public array $calls = [];

            public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
            {
                $this->calls[] = ['acquire', $key, $fingerprint, $token, $lockTtl];
                return null;
            }

            public function save(string $key, string $token, StoredResponse $response, int $ttl): void
            {
                $this->calls[] = ['save', $key, $token, $response, $ttl];
            }

            public function release(string $key, string $token): void
            {
                $this->calls[] = ['release', $key, $token];
            }
        };
    }

    /**
     * What the storage gets: nothing of the caller or the payload in plain text, the times of the endpoint, one token per request
     */
    public function testTheStorageGetsHashesAndTheTimesOfTheEndpoint(): void
    {
        $storage = self::recordingStorage();
        $middleware = $this->middleware(storage: static fn (): IdempotencyStorageInterface => $storage);
        $private = self::api(new IdempotencyPolicy(ttl: '2 hours', lockTtl: '45 seconds'), new BearerTokenAuthorization(new StaticTokenRepository([]), new StaticIpDetector('127.0.0.1')));
        $handler = self::handler(static fn (ServerRequestInterface $request, int $call): ResponseInterface => new Response($call === 2 ? 502 : 201, ['X-One' => ['1', '2']], 'body'));

        $middleware->process(self::request($private, identity: 'alice', url: self::URL . '?currency=EUR'), $handler);
        $middleware->process(self::request(), $handler);

        $scope = hash('sha256', '8:identity5:alice4:POST23:/api/v1/payments/create5:key-1');
        $fingerprint = hash('sha256', '12:currency=EUR16:application/json13:{"amount":10}2:N;');
        $publicScope = hash('sha256', '6:public0:4:POST23:/api/v1/payments/create5:key-1');
        $publicFingerprint = hash('sha256', '0:16:application/json13:{"amount":10}2:N;');
        [$acquire, $save, $publicAcquire, $release] = $storage->calls;
        $this->assertSame(['acquire', $scope, $fingerprint, 45], [$acquire[0], $acquire[1], $acquire[2], $acquire[4]]);
        $this->assertMatchesRegularExpression('~^[0-9a-f]{32}$~', $acquire[3], 'the token is 16 random bytes');
        $this->assertEquals(['save', $scope, $acquire[3], new StoredResponse(201, ['X-One' => ['1', '2']], 'body'), 7200], $save);
        $this->assertSame(['acquire', $publicScope, $publicFingerprint, 300], [$publicAcquire[0], $publicAcquire[1], $publicAcquire[2], $publicAcquire[4]]);
        $this->assertSame(['release', $publicScope, $publicAcquire[3]], $release, 'a 5xx frees the key with the token of its request');
        $this->assertNotSame($acquire[3], $publicAcquire[3], 'every request has its own token');
        $this->assertCount(4, $storage->calls);
    }

    /**
     * The fingerprint is kept with the response for the ttl, so a version that built it in another way would answer 422
     * to a retry of a request the version before it had taken
     */
    public function testTheFingerprintOfAFormWithFilesIsBuiltTheSameWayInEveryVersion(): void
    {
        $storage = self::recordingStorage();
        $middleware = $this->middleware(storage: static fn (): IdempotencyStorageInterface => $storage);
        $request = self::request(headers: ['Idempotency-Key' => 'key-1', 'Content-Type' => 'multipart/form-data; boundary=x'], body: '')
            ->withParsedBody(['amount' => '10'])
            ->withUploadedFiles([
                'doc' => new UploadedFile(Stream::create('one'), 3, UPLOAD_ERR_OK, 'a.txt'),
                'more' => ['x' => new UploadedFile(Stream::create(''), 0, UPLOAD_ERR_NO_FILE, 'b.txt')],
            ]);

        $middleware->process($request, self::handler());

        $form = '0:19:multipart/form-data0:28:a:1:{s:6:"amount";s:2:"10";}';
        $doc = '5:3:doc5:a.txt1:064:' . hash('sha256', 'one');
        $nested = '9:4:more1:x5:b.txt1:40:';
        $this->assertSame(hash('sha256', $form . $doc . $nested), $storage->calls[0][2] ?? null);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function missingIdentities(): iterable
    {
        yield 'no identity' => [null];
        yield 'an empty identity' => [''];
    }

    #[DataProvider('missingIdentities')]
    public function testAnAuthorizationThatDoesNotSayWhoCalledIsRefused(?string $identity): void
    {
        $authorization = new class implements ApiAuthorizationInterface {
            public function authorized(): bool
            {
                return true;
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }
        };
        $middleware = $this->middleware();
        $handler = self::handler();

        $response = $middleware->process(self::request(self::api(authorization: $authorization), identity: $identity), $handler);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(
            ['status' => 'error', 'message' => 'Internal server error', 'detail' => 'The endpoint POST v1/payments/create is idempotent, but its authorization ' . $authorization::class . ' gives no identity of the caller, so one caller would get the kept response of another. Implement Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface in the authorization.'],
            json_decode((string) $response->getBody(), true),
        );
        $this->assertSame(0, $handler->calls, 'all callers would share one key');
        $this->assertStringContainsString('gives no identity of the caller', $this->logged('exception'));
    }

    public function testAStorageThatFailsRefusesTheRequestWithoutRunningTheHandler(): void
    {
        $storage = new class implements IdempotencyStorageInterface {
            public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
            {
                throw new IdempotencyStorageException('Redis is down');
            }

            public function save(string $key, string $token, StoredResponse $response, int $ttl): void
            {
            }

            public function release(string $key, string $token): void
            {
            }
        };
        $handler = self::handler();
        $request = self::request()->withAttribute(RequestAttributes::PARAMS, ['amount' => 10]);
        $errorHandler = self::recordingErrorHandler();

        $response = $this->middleware($errorHandler, static fn (): IdempotencyStorageInterface => $storage)->process($request, $handler);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('{"status":"error","message":"Internal server error","detail":"Redis is down"}', (string) $response->getBody());
        $this->assertSame(0, $handler->calls, 'without the storage a repeated request would run twice');
        $this->assertSame([['amount' => 10]], $errorHandler->params, 'the error handler gets the params of the request');
        $this->assertStringContainsString('Redis is down', $this->logged('exception'));

        $noParams = $this->middleware($errorHandler, static fn (): IdempotencyStorageInterface => $storage)->process(self::request()->withAttribute(RequestAttributes::PARAMS, 'broken'), $handler);
        $this->assertSame(500, $noParams->getStatusCode());
        $this->assertSame([['amount' => 10], []], $errorHandler->params);
    }

    public function testAnIdempotentEndpointWithoutAStorageIsRefused(): void
    {
        $handler = self::handler();

        $response = $this->middleware(storage: static fn (): ?IdempotencyStorageInterface => null)->process(self::request(), $handler);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(
            ['status' => 'error', 'message' => 'Internal server error', 'detail' => 'The endpoint POST v1/payments/create is idempotent, but there is no storage for the idempotency keys. Set api.idempotency.storage, register a service implementing Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface, or call ApiPresenter::setIdempotencyStorage().'],
            json_decode((string) $response->getBody(), true),
        );
        $this->assertSame(0, $handler->calls);
    }

    /**
     * The default error handler, which also notes the params it was given with an exception
     *
     * @return ErrorHandlerInterface&object{params: list<array<mixed>>}
     */
    private static function recordingErrorHandler(): ErrorHandlerInterface
    {
        return new class (new DefaultErrorHandler(new StaticConfigurator(true))) implements ErrorHandlerInterface {
            /** @var list<array<mixed>> */
            public array $params = [];

            public function __construct(private readonly DefaultErrorHandler $inner)
            {
            }

            public function handle(\Throwable $exception, array $params): ApiResponse
            {
                $this->params[] = $params;
                return $this->inner->handle($exception, $params);
            }

            public function handleInputParams(array $errors): ApiResponse
            {
                return $this->inner->handleInputParams($errors);
            }

            public function handleSchema(array $errors, array $params): ApiResponse
            {
                return $this->inner->handleSchema($errors, $params);
            }

            public function handleAuthorization(ApiAuthorizationInterface $auth, array $params): ApiResponse
            {
                return $this->inner->handleAuthorization($auth, $params);
            }

            public function handleAuthorizationException(\Throwable $exception, array $params): ApiResponse
            {
                return $this->inner->handleAuthorizationException($exception, $params);
            }

            public function handleForbidden(ApiAuthorizationInterface $auth, array $params): ApiResponse
            {
                return $this->inner->handleForbidden($auth, $params);
            }

            public function handleNotFound(EndpointInterface $endpoint): ApiResponse
            {
                return $this->inner->handleNotFound($endpoint);
            }

            public function handleRateLimit(RateLimitResponse $rateLimit): ApiResponse
            {
                return $this->inner->handleRateLimit($rateLimit);
            }

            public function handleUnsupportedMediaType(string $detail): ApiResponse
            {
                return $this->inner->handleUnsupportedMediaType($detail);
            }

            public function handlePreconditionFailed(): ApiResponse
            {
                return $this->inner->handlePreconditionFailed();
            }
        };
    }

    /**
     * A storage that fails after the key was taken
     *
     * @return IdempotencyStorageInterface&object{released: int}
     */
    private static function failingAfterAcquire(): IdempotencyStorageInterface
    {
        return new class implements IdempotencyStorageInterface {
            public int $released = 0;

            public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
            {
                return null;
            }

            public function save(string $key, string $token, StoredResponse $response, int $ttl): void
            {
                throw new IdempotencyStorageException('the response is too large');
            }

            public function release(string $key, string $token): void
            {
                $this->released++;
                throw new IdempotencyStorageException('Redis went away');
            }
        };
    }

    public function testAResponseThatCannotBeKeptIsStillSent(): void
    {
        $storage = self::failingAfterAcquire();
        $middleware = $this->middleware(storage: static fn (): IdempotencyStorageInterface => $storage);

        $response = $middleware->process(self::request(), self::handler());

        $this->assertSame([201, ['Content-Type' => ['application/json'], 'Location' => ['/payments/1']], '{"payment":1}'], self::sent($response), 'the handler has run, the client gets its response');
        $this->assertStringContainsString('the response is too large', $this->logged('exception'));
        $this->assertSame(0, $storage->released, 'the key stays held, a retry must not run the handler again while the first response is on its way');
    }

    public function testAKeyThatCannotBeFreedDoesNotHideTheErrorOfTheHandler(): void
    {
        $storage = self::failingAfterAcquire();
        $middleware = $this->middleware(storage: static fn (): IdempotencyStorageInterface => $storage);

        $failed = $middleware->process(self::request(), self::handler(static fn (): ResponseInterface => new Response(503, [], 'unavailable')));
        $this->assertSame([503, [], 'unavailable'], self::sent($failed));
        $this->assertStringContainsString('Redis went away', $this->logged('exception'));

        try {
            $middleware->process(self::request(), self::handler(static fn (): never => throw new \RuntimeException('database down')));
            $this->fail('the exception of the handler is not replaced');
        } catch (\RuntimeException $e) {
            $this->assertSame('database down', $e->getMessage());
        }
        $this->assertSame(2, $storage->released);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cookieHeaders(): iterable
    {
        yield 'Set-Cookie' => ['Set-Cookie'];
        yield 'set-cookie' => ['set-cookie'];
        yield 'SET-COOKIE' => ['SET-COOKIE'];
    }

    #[DataProvider('cookieHeaders')]
    public function testACookieOfTheFirstResponseIsNotSentAgain(string $header): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (): ResponseInterface => new Response(201, [$header => ['session=abc', 'theme=dark'], 'X-Kept' => 'yes'], 'created'));

        $first = $middleware->process(self::request(), $handler);
        $repeated = $middleware->process(self::request(), $handler);

        $this->assertSame(['session=abc', 'theme=dark'], $first->getHeader('Set-Cookie'), 'the client of the first request gets its cookies');
        $this->assertSame([201, ['X-Kept' => ['yes'], 'Idempotent-Replayed' => ['true']], 'created'], self::sent($repeated), 'on an endpoint without an authorization everyone who knows the key gets the response');
    }

    /**
     * A header name of digits only, such as 123, is a valid HTTP token that PHP keeps under an int key
     */
    public function testAHeaderNamedWithDigitsOnlyIsSentAgain(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (): ResponseInterface => new Response(201, ['123' => 'x'], 'created'));

        $middleware->process(self::request(), $handler);
        $repeated = $middleware->process(self::request(), $handler);

        $this->assertSame([201, ['x'], ['true'], 'created'], [$repeated->getStatusCode(), $repeated->getHeader('123'), $repeated->getHeader('Idempotent-Replayed'), (string) $repeated->getBody()]);
    }

    public function testTheHandlerReadsTheBodyAndTheFilesFromTheirStart(): void
    {
        $middleware = $this->middleware();
        // a middleware of the project has read both files
        $upload = Stream::create('file content');
        $upload->getContents();
        $otherUpload = Stream::create('other content');
        $otherUpload->getContents();
        $read = [];
        $handler = self::handler(static function (ServerRequestInterface $request) use (&$read): ResponseInterface {
            $files = $request->getUploadedFiles();
            $read = [$request->getBody()->getContents(), $files['doc'] instanceof UploadedFile ? $files['doc']->getStream()->getContents() : null];
            return new Response(201);
        });

        $middleware->process(self::request()->withUploadedFiles(['doc' => new UploadedFile($upload, 12, UPLOAD_ERR_OK, 'a.txt')]), $handler);
        $other = $middleware->process(self::request()->withUploadedFiles(['doc' => new UploadedFile($otherUpload, 13, UPLOAD_ERR_OK, 'a.txt')]), $handler);

        $this->assertSame(['{"amount":10}', 'file content'], $read);
        $this->assertSame(422, $other->getStatusCode(), 'the files were hashed from their start, although they had been read');
    }

    public function testTheBodyOfTheFirstResponseIsKeptAndStillSentToTheClient(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (): ResponseInterface => new Response(201, [], 'created'));

        $first = $middleware->process(self::request(), $handler);

        $this->assertSame('created', $first->getBody()->getContents(), 'the body was read to be kept, the client still gets it from its start');
        $this->assertSame('created', $middleware->process(self::request(), $handler)->getBody()->getContents());
    }

    /**
     * Without a middleware of the project the bridge leaves a response to Nette unrendered, with an empty PSR-7 body
     */
    public function testAResponseOfTheLibraryIsRenderedToBeKept(): void
    {
        $middleware = $this->middleware();
        $handler = self::handler(static fn (ServerRequestInterface $request): ResponseInterface => HttpBridge::of($request)->response(new JsonApiResponse(201, ['payment' => 1])));
        $request = self::request();
        HttpBridge::of($request)->passThrough(true);

        $first = $middleware->process($request, $handler);
        $repeated = $middleware->process($request, $handler);

        $this->assertSame('{"payment":1}', (string) $first->getBody());
        $this->assertSame([201, '{"payment":1}'], [$repeated->getStatusCode(), (string) $repeated->getBody()]);
        $this->assertSame(['application/json; charset=utf-8'], $repeated->getHeader('Content-Type'));
        $this->assertSame(['true'], $repeated->getHeader('Idempotent-Replayed'));
    }

    public function testTheErrorsAreAnsweredInTheFormatOfTheErrorHandler(): void
    {
        $middleware = $this->middleware(new ProblemDetailsErrorHandler(new StaticConfigurator(false), 'https://api.example.com/problems'));
        $during = null;
        $handler = self::handler(static function () use ($middleware, &$during): ResponseInterface {
            $during = $middleware->process(self::request(), self::handler());
            return new Response(201);
        });

        $middleware->process(self::request(), $handler);
        $mismatch = $middleware->process(self::request(body: '{"amount":11}'), $handler);

        $this->assertSame(409, $during?->getStatusCode());
        $this->assertSame(['application/problem+json; charset=utf-8'], $during->getHeader('Content-Type'));
        $this->assertSame(
            ['type' => 'https://api.example.com/problems/idempotency-conflict', 'status' => 409, 'title' => 'Conflict', 'detail' => 'A request with this Idempotency-Key is still being processed.'],
            json_decode((string) $during->getBody(), true),
        );
        $this->assertSame(422, $mismatch->getStatusCode());
        $this->assertSame(
            ['type' => 'https://api.example.com/problems/idempotency-key-reused', 'status' => 422, 'title' => 'Unprocessable Content', 'detail' => 'This Idempotency-Key was already used with a different request.'],
            json_decode((string) $mismatch->getBody(), true),
        );
    }

    public function testItRunsOnlyAfterTheEndpointLookupOfThePresenter(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('IdempotencyMiddleware runs after the endpoint lookup of ApiPresenter, the request has no "nette-api.api" attribute.');
        $this->middleware()->process(new ServerRequest('POST', self::URL, ['Idempotency-Key' => 'key-1']), self::handler());
    }
}
