<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Closure;
use DateTimeImmutable;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Test\Error\LogDirectory;

/**
 * Issue #201 on an endpoint that also uses issue #202: a PATCH with an Idempotency-Key whose handler checks If-Match and
 * answers with an ETag, in an API with api: caching:. The key is answered before the handler compares the versions, and
 * the kept response is sent again with the caching headers it had.
 *
 * Nette sends headers with header(); in CLI they are only observable through xdebug_get_headers()
 */
#[RequiresFunction('xdebug_get_headers')]
final class IdempotencyWithConditionalRequestsTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    private Pipeline $pipeline;

    /** the version of the article, as examples/etag counts it: the ETag is "v" and this number */
    private int $version = 1;

    private int $writes = 0;

    protected function setUp(): void
    {
        $this->setUpLogDirectory();

        $handler = new class (fn (): int => $this->version, function (): void {
            $this->version++;
            $this->writes++;
        }) extends BaseHandler {
            /**
             * @param Closure(): int $version
             * @param Closure(): void $write
             */
            public function __construct(private readonly Closure $version, private readonly Closure $write)
            {
                parent::__construct();
            }

            public function params(): array
            {
                return [new GetInputParam('title')->setRequired()];
            }

            public function handle(array $params): ResponseInterface
            {
                if ($failed = $this->preconditionFailed('v' . ($this->version)())) {
                    return $failed;
                }
                ($this->write)();

                return new JsonApiResponse(200, ['id' => 1, 'title' => $params['title']])
                    ->withETag('v' . ($this->version)())
                    ->withLastModified(new DateTimeImmutable('2026-01-15T11:00:00+01:00'));
            }
        };

        $this->pipeline = new Pipeline(withMiddlewares: false);
        $this->pipeline->decider->addApi(new EndpointIdentifier('PATCH', '1', 'articles', 'rename'), $handler, new NoAuthorization(), idempotency: new IdempotencyPolicy());
        $this->pipeline->presenter->setIdempotencyStorage(new InMemoryIdempotencyStorage());
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $this->tearDownLogDirectory();
    }

    public function testARepeatedChangeGetsItsFirstAnswerWithItsETagAndNotA412(): void
    {
        $request = ['If-Match' => '"v1"', 'Idempotency-Key' => 'rename-1'];

        [$status, $headers, $body] = $this->rename($request);
        [$statusAgain, $headersAgain, $bodyAgain] = $this->rename($request);

        $this->assertSame(200, $status);
        $this->assertSame('"v2"', $headers['etag']);
        $this->assertSame('Thu, 15 Jan 2026 10:00:00 GMT', $headers['last-modified']);
        $this->assertSame('{"id":1,"title":"Renamed"}', $body);
        $this->assertArrayNotHasKey('idempotent-replayed', $headers);

        $this->assertSame(200, $statusAgain, 'the article is at v2 now, the handler would answer the If-Match of the retry with 412');
        $this->assertSame('true', $headersAgain['idempotent-replayed']);
        $this->assertSame($headers['etag'], $headersAgain['etag']);
        $this->assertSame($headers['last-modified'], $headersAgain['last-modified']);
        $this->assertSame($body, $bodyAgain);
        $this->assertSame(1, $this->writes);

        [$withoutKey] = $this->rename(['If-Match' => '"v1"']);
        $this->assertSame(412, $withoutKey);
        $this->assertSame(1, $this->writes);
    }

    public function testA412OfTheHandlerIsKeptLikeItsOther4xxAnswers(): void
    {
        $this->version = 2;

        [$stale] = $this->rename(['If-Match' => '"v1"', 'Idempotency-Key' => 'rename-1']);
        // the client read the article again; the headers are not part of what makes a request the same
        [$sameKey, $sameKeyHeaders] = $this->rename(['If-Match' => '"v2"', 'Idempotency-Key' => 'rename-1']);

        $this->assertSame(412, $stale);
        $this->assertSame(412, $sameKey);
        $this->assertSame('true', $sameKeyHeaders['idempotent-replayed']);
        $this->assertSame(0, $this->writes);

        [$newKey, $newKeyHeaders] = $this->rename(['If-Match' => '"v2"', 'Idempotency-Key' => 'rename-2']);

        $this->assertSame(200, $newKey);
        $this->assertArrayNotHasKey('idempotent-replayed', $newKeyHeaders);
        $this->assertSame(1, $this->writes);
    }

    public function testTheKeptResponseHasTheDefaultCacheControlOfTheApi(): void
    {
        $this->pipeline->presenter->setCaching(new CachingConfig('no-store'));

        [, $headers] = $this->rename(['Idempotency-Key' => 'rename-1']);
        [, $headersAgain] = $this->rename(['Idempotency-Key' => 'rename-1']);
        [, $withoutKey] = $this->rename([]);

        $this->assertSame('no-store', $withoutKey['cache-control']);
        $this->assertSame('no-store', $headers['cache-control'], 'a request with a key is answered like one without it');
        $this->assertArrayNotHasKey('expires', $headers);
        $this->assertSame('true', $headersAgain['idempotent-replayed']);
        $this->assertSame('no-store', $headersAgain['cache-control']);
        $this->assertArrayNotHasKey('expires', $headersAgain);
    }

    /**
     * PATCH /api/v1/articles/rename?title=Renamed
     *
     * @param array<string, string> $headers
     * @return array{int, array<string, string>, string} status, headers by their name in lower case, body
     */
    private function rename(array $headers): array
    {
        $query = ['title' => 'Renamed'];
        $this->pipeline->httpRequest = new Request(new UrlScript('https://api.example.com/api/v1/articles/rename?' . http_build_query($query), '/'), headers: $headers, method: 'PATCH');

        // without it the list would still hold the headers of the response before
        header_remove();
        $response = $this->pipeline->run('1', 'articles', 'rename', $query, 'PATCH');
        ob_start();
        $response->send($this->pipeline->httpRequest, $this->pipeline->presenter->response);
        $body = (string) ob_get_clean();

        $sent = [];
        foreach (xdebug_get_headers() as $line) {
            [$name, $value] = explode(':', $line, 2);
            $sent[strtolower($name)] = trim($value);
        }

        return [$this->pipeline->presenter->response->getCode(), $sent, $body];
    }
}
