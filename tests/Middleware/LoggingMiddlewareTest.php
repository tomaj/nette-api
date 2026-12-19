<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Nyholm\Psr7\Response;
use Tomaj\NetteApi\Psr\HttpBridge;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Logger\ApiLoggerInterface;
use Tomaj\NetteApi\Logger\LogMasking;
use Tomaj\NetteApi\Middleware\LoggingMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;

/**
 * The request log of 3.x as a middleware: the logger gets the answer's code, the masked headers and URI, the address
 * and the time; a logger that fails never loses the answer.
 */
final class LoggingMiddlewareTest extends TestCase
{
    use LogDirectory;

    private function logger(bool $fails = false): ApiLoggerInterface
    {
        return new class ($fails) implements ApiLoggerInterface {
            /** @var list<list<mixed>> */
            public array $calls = [];

            public function __construct(private readonly bool $fails)
            {
            }

            public function log(int $responseCode, string $requestMethod, string $requestHeader, string $requestUri, string $requestIp, string $requestAgent, int $responseTime, string $requestId): bool
            {
                $this->calls[] = func_get_args();
                return $this->fails ? throw new \RuntimeException('log down') : true;
            }
        };
    }

    /**
     * @param list<ApiAuthorizationInterface> $authorizations
     */
    private function middleware(?ApiLoggerInterface $logger, array $authorizations = [], ?\Closure $ip = null): LoggingMiddleware
    {
        return new LoggingMiddleware(
            static fn (): ?ApiLoggerInterface => $logger,
            new LogMasking(),
            static fn (): array => $authorizations,
            $ip ?? static fn (): StaticIpDetector => new StaticIpDetector('198.51.100.1'),
        );
    }

    public function testTheLoggerGetsTheAnswerTheMaskedRequestAndTheAddressOfThePresenter(): void
    {
        $logger = $this->logger();
        $request = Support::request(['User-Agent' => 'curl/8', 'X-Key' => 'secret-key'])
            ->withAttribute(RequestAttributes::IP, static fn (): string => '203.0.113.9')
            ->withAttribute(RequestAttributes::STARTED, microtime(true) - 2);
        $authorization = new HeaderApiKeyAuthentication('X-Key', new StaticTokenRepository(['k' => '*']), new StaticIpDetector('127.0.0.1'));

        $response = $this->middleware($logger, [$authorization])->process($request, Support::handler(new Response(201)));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertCount(1, $logger->calls);
        [$code, $method, $headers, $uri, $ip, $agent, $time] = $logger->calls[0];
        $this->assertSame(201, $code);
        $this->assertSame('GET', $method);
        $this->assertStringNotContainsString('secret-key', (string) $headers);
        $this->assertStringContainsString('X-Key', (string) $headers);
        $this->assertSame('/api/v1/users/list', $uri);
        $this->assertSame('203.0.113.9', $ip);
        $this->assertSame('curl/8', $agent);
        $this->assertGreaterThanOrEqual(2000, $time);
        $this->assertLessThan(5000, $time);
    }

    /**
     * Issue 208: an API key behind role and ACL rules is a secret like any other API key.
     * The names are ones the default lists do not mask, and the Cookie header is taken off the list, so only the authorizations can hide the values.
     */
    public function testTheKeysOfAuthorizationsBehindRulesAreMaskedToo(): void
    {
        $tokens = new StaticTokenRepository(['k' => '*']);
        $ip = new StaticIpDetector('127.0.0.1');
        $rules = [new Authorize(role: 'admin')];
        $authorizations = [
            new AclAuthorization(new HeaderApiKeyAuthentication('X-Newsroom-Badge', $tokens, $ip), $rules),
            new AclAuthorization(new CookieApiKeyAuthentication('newsroom', $tokens, $ip), $rules),
            new AclAuthorization(new QueryApiKeyAuthentication('badge', $tokens, $ip), $rules),
        ];
        $masking = new LogMasking();
        $masking->removeHeader('Cookie', 'removeLogMaskedHeader');
        $logger = $this->logger();
        $middleware = new LoggingMiddleware(
            static fn (): ApiLoggerInterface => $logger,
            $masking,
            static fn (): array => $authorizations,
            static fn (): StaticIpDetector => new StaticIpDetector('198.51.100.1'),
        );
        $uri = '/api/v1/articles?badge=badge-in-query&page=2';
        $bridge = new HttpBridge(new Request(new UrlScript('https://api.example.com' . $uri, '/')));
        $request = $bridge->request([
            'REQUEST_URI' => $uri,
            'HTTP_X_NEWSROOM_BADGE' => 'badge-in-header',
            'HTTP_COOKIE' => 'newsroom=badge-in-cookie; theme=dark',
        ]);

        $middleware->process($request, Support::handler(new Response(200)));

        $this->assertCount(1, $logger->calls);
        [, , $headers, $uri] = $logger->calls[0];
        $this->assertStringNotContainsString('badge-in-header', (string) $headers);
        $this->assertStringNotContainsString('badge-in-cookie', (string) $headers);
        $this->assertStringContainsString('theme=dark', (string) $headers, 'only the key cookie is masked');
        $this->assertStringNotContainsString('badge-in-query', (string) $uri);
        $this->assertStringContainsString('page=2', (string) $uri);
    }

    public function testWithoutAnAddressOfThePresenterTheIpDetectorIsAsked(): void
    {
        $logger = $this->logger();

        $this->middleware($logger)->process(Support::request(), Support::handler());

        $this->assertSame('198.51.100.1', $logger->calls[0][4]);
    }

    public function testWithoutALoggerTheAnswerPassesAndNothingIsRead(): void
    {
        $response = $this->middleware(null, [], static fn (): never => throw new \LogicException('not read'))->process(Support::request(), Support::handler());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('', $this->logged('exception'));
    }

    public function testAFailingLoggerKeepsTheAnswerAndIsWrittenToTheTracyLog(): void
    {
        $response = $this->middleware($this->logger(true))->process(Support::request(), Support::handler(new Response(202)));

        $this->assertSame(202, $response->getStatusCode());
        $this->assertStringContainsString('log down', $this->logged('exception'));
    }

    public function testAFailingIpDetectorKeepsTheAnswer(): void
    {
        $logger = $this->logger();

        $response = $this->middleware($logger, [], static fn (): never => throw new \RuntimeException('no detector'))->process(Support::request(), Support::handler());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([], $logger->calls);
        $this->assertStringContainsString('no detector', $this->logged('exception'));
    }
}
