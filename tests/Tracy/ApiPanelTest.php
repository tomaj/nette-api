<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Tracy;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\RequiresMethod;
use Nette\Application\Request;
use Tomaj\NetteApi\Misc\CorsOriginAllowlist;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Tomaj\NetteApi\Response\NotModifiedResponse;
use Tomaj\NetteApi\RateLimit\RateLimitStage;
use Tomaj\NetteApi\ValidationResult\ValidationResultInterface;
use Tomaj\NetteApi\ValidationResult\ValidationResult;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use DateTimeImmutable;
use Nette\Http\FileUpload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Tomaj\NetteApi\Authorization\BasicAuthentication;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Idempotency\IdempotencyRecord;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\StoredResponse;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;
use Tomaj\NetteApi\Logger\LogMaskMode;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Misc\IpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\Pagination\InvalidPaginationException;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\InputParam;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\RateLimit\RateLimitContext;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\RateLimit\RateLimitResult;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\TextApiResponse;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tomaj\NetteApi\Tracy\ApiPanel;
use Nette\Security\SimpleIdentity;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\IdentityResolverInterface;
use Tomaj\NetteApi\Test\Security\GivenCaller;
use Tomaj\NetteApi\Test\Security\NewsroomPermission;
use Nette\Security\IIdentity;
use Tracy\Debugger;

/**
 * Issue 207: a developer sees in the Tracy panel what happened in an API request, with secrets masked, and nothing
 * is collected outside debug mode.
 */
#[RequiresMethod(Debugger::class, 'log')]
final class ApiPanelTest extends TestCase
{
    use PanelHarness;

    public function testAMatchedRequest(): void
    {
        $this->enableTracy();
        $this->endpoint(
            'GET',
            'users',
            new ClosureHandler(static fn (array $params): JsonApiResponse => new JsonApiResponse(200, ['role' => $params['role']]), [ClosureHandler::role()]),
            new BearerTokenAuthorization(new StaticTokenRepository(['good-token' => '*']), new IpDetector()),
            self::limiter(true, 4, 3, 60, null),
        );
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer good-token';

        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users?role=admin', ['Authorization' => 'Bearer good-token', 'Origin' => 'https://app.example.com', 'Accept' => 'application/json'], ['role' => 'admin']));
        $presenter->setCorsAllowedOrigins(['https://app.example.com']);
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));

        $sections = $this->sections();
        $this->assertSame(['Endpoint', 'Authorization', 'Params', 'Validation errors', 'Exceptions', 'Rate limit', 'CORS', 'Timing', 'Request', 'Response'], array_keys($sections));
        $this->assertSame(['Match' => 'GET v1/users', 'Version' => '1', 'Handler' => ClosureHandler::class], $sections['Endpoint']);
        $this->assertSame(['Class' => BearerTokenAuthorization::class, 'Result' => 'authorized', 'Identity' => '***'], $sections['Authorization']);
        $this->assertSame(['role' => 'admin'], $sections['Params']);
        $this->assertSame([], $sections['Validation errors']);
        $this->assertSame([], $sections['Exceptions']);
        $this->assertSame(['test (BeforeAuthorization)' => 'accepted, 3 of 4 left, window 60 s', 'test (AfterAuthorization)' => 'accepted, 3 of 4 left, window 60 s'], $sections['Rate limit']);
        $this->assertSame([
            'Setting' => CorsOriginAllowlist::class,
            'Request origin' => 'https://app.example.com',
            'Decision' => 'allows https://app.example.com',
            'Access-Control-Allow-Methods' => 'POST, DELETE, PUT, PATCH, GET, OPTIONS',
            'Vary' => 'Origin',
            'Access-Control-Allow-Origin' => 'https://app.example.com',
        ], $sections['CORS']);
        $this->assertSame(['Params', 'Authorization', 'Handler', 'Output', 'Total'], array_keys($sections['Timing']));
        foreach ($sections['Timing'] as $time) {
            $this->assertMatchesRegularExpression('~^\d\.\d ms$|^\d{2,} ms$~', $time);
        }
        $this->assertSame([
            'URL' => 'GET /api/v1/users?role=admin',
            'Header authorization' => '***',
            'Header origin' => 'https://app.example.com',
            'Header accept' => 'application/json',
            'Query role' => 'admin',
        ], array_diff_key($sections['Request'], ['Header Host' => true, 'Request ID' => true]));
        // issue #204: the request ID of the response header is in the request section, the request sent none
        $this->assertSame($sections['Response']['Header X-Request-Id'], $sections['Request']['Request ID']);
        $this->assertMatchesRegularExpression('~^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$~', $sections['Request']['Request ID']);
        $this->assertSame('200', $sections['Response']['Status']);
        $this->assertSame('application/json', $sections['Response']['Header Content-Type']);
        $this->assertSame('"test";q=4;w=60, "test";q=4;w=60', $sections['Response']['Header RateLimit-Policy']);
        $this->assertSame("{\n    \"role\": \"admin\"\n}", $sections['Response']['Body']);
        $this->assertMatchesRegularExpression('~^API GET /api/v1/users 200 · \d+(\.\d)? ms$~', $this->tab());
        $this->assertStringContainsString('<h1>API GET /api/v1/users 200 · ', $this->panel->getPanel());
    }

    public function testNoMatchListsTheRegisteredEndpoints(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());
        $this->endpoint('POST', 'login', new EchoHandler());

        $this->send('GET', 'orders');

        $sections = $this->sections();
        $this->assertSame(['Match' => 'no match', 'Candidate' => 'GET v1/users | POST v1/login'], $sections['Endpoint']);
        $this->assertSame('404', $sections['Response']['Status']);
    }

    public function testARefusedAuthorization(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler(), new BearerTokenAuthorization(new StaticTokenRepository([]), new IpDetector()));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer bad-token';

        $this->send('GET', 'users', $this->httpRequest('GET', '/api/v1/users', ['Authorization' => 'Bearer bad-token']));

        $sections = $this->sections();
        $this->assertSame(['Class' => BearerTokenAuthorization::class, 'Result' => 'refused', 'Error message' => "Token doesn't exists or isn't active"], $sections['Authorization']);
        $this->assertSame(['Params', 'Authorization', 'Total'], array_keys($sections['Timing']));
        $this->assertSame('401', $sections['Response']['Status']);
    }

    public function testAnAuthorizationThatThrows(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler(), new class implements ApiAuthorizationInterface {
            public function authorized(): bool
            {
                throw new RuntimeException('database is down');
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }
        });

        $this->send('GET', 'users');

        $sections = $this->sections();
        $this->assertSame('not asked, or it threw', $sections['Authorization']['Result']);
        $this->assertSame([RuntimeException::class => 'database is down'], $sections['Exceptions']);
    }

    public function testAnIdentityThatThrows(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler(), new class implements ApiAuthorizationInterface, AuthorizationIdentityInterface {
            public function authorized(): bool
            {
                return true;
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }

            public function getIdentity(): ?string
            {
                throw new RuntimeException('no identity');
            }
        });

        $this->send('GET', 'users');

        $this->assertSame([RuntimeException::class => 'no identity'], $this->sections()['Exceptions']);
    }

    public function testWrongInputShowsItsValidationErrors(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, []), [ClosureHandler::role()]));

        $this->send('GET', 'users', $this->httpRequest('GET', '/api/v1/users?role=guest', query: ['role' => 'guest']));

        $sections = $this->sections();
        $this->assertSame(['role' => "[\n    \"Field contains not available value(s)\"\n]"], $sections['Validation errors']);
        $this->assertSame([], $sections['Params']);
        $this->assertSame('400', $sections['Response']['Status']);
    }

    public function testAnInvalidPageIsAValidationError(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static function (): never {
            throw new InvalidPaginationException('page', 'too high');
        }));

        $this->send('GET', 'users');

        $this->assertSame(['page' => "[\n    \"too high\"\n]"], $this->sections()['Validation errors']);
    }

    public function testExceptionsOfTheHandlerAndOfTheParams(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'handler', new ClosureHandler(static function (): never {
            throw new RuntimeException('boom');
        }));
        $this->endpoint('GET', 'params', new class extends BaseHandler {
            public function params(): array
            {
                throw new RuntimeException('params boom');
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }
        });

        $this->send('GET', 'handler');
        $sections = $this->sections();
        $this->assertSame([RuntimeException::class => 'boom'], $sections['Exceptions']);
        $this->assertSame(['Params', 'Authorization', 'Handler', 'Total'], array_keys($sections['Timing']));

        $this->send('GET', 'params');
        $sections = $this->sections();
        $this->assertSame([RuntimeException::class => 'params boom'], $sections['Exceptions']);
        $this->assertSame('500', $sections['Response']['Status']);
    }

    public function testAnIdempotencyStorageThatThrowsIsListedAmongTheExceptions(): void
    {
        $this->enableTracy();
        $this->decider->addApi(new EndpointIdentifier('POST', '1', 'orders'), new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, [])), new NoAuthorization(), idempotency: new IdempotencyPolicy());
        $request = $this->httpRequest('POST', '/api/v1/orders', ['Idempotency-Key' => 'order-1']);
        $presenter = $this->presenter($request);
        $presenter->setIdempotencyStorage(new class implements IdempotencyStorageInterface {
            public function acquire(string $key, string $fingerprint, string $token, int $lockTtl): ?IdempotencyRecord
            {
                throw new RuntimeException('Redis is down');
            }

            public function save(string $key, string $token, StoredResponse $response, int $ttl): void
            {
            }

            public function release(string $key, string $token): void
            {
            }
        });

        $presenter->run(new Request('Api:Api:default', 'POST', ['version' => '1', 'package' => 'orders']));

        $sections = $this->sections();
        $this->assertSame([RuntimeException::class => 'Redis is down'], $sections['Exceptions']);
        $this->assertSame('500', $sections['Response']['Status']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function refusedIdempotencyKeys(): iterable
    {
        yield 'no key' => [[], 'The Idempotency-Key header is required.'];
        yield 'a key too long' => [['Idempotency-Key' => str_repeat('a', 256)], 'The Idempotency-Key header must have 1 to 255 characters.'];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('refusedIdempotencyKeys')]
    public function testARefusedIdempotencyKeyIsAValidationError(array $headers, string $message): void
    {
        $this->enableTracy();
        $this->decider->addApi(new EndpointIdentifier('POST', '1', 'orders'), new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, [])), new NoAuthorization(), idempotency: new IdempotencyPolicy(required: true));

        $this->send('POST', 'orders', $this->httpRequest('POST', '/api/v1/orders', $headers));

        $this->assertSame(['Idempotency-Key' => "[\n    \"$message\"\n]"], $this->sections()['Validation errors']);
    }

    public function testARejectedAndAFailingRateLimit(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'limited', new EchoHandler(), rateLimit: self::limiter(false, 1, 0, 0, 30));
        $this->endpoint('GET', 'broken', new EchoHandler(), rateLimit: new class implements RateLimiterInterface {
            public function consume(RateLimitContext $context, int $cost = 1): array
            {
                throw new RuntimeException('storage is down');
            }
        });

        $this->send('GET', 'limited');
        $sections = $this->sections();
        $this->assertSame(['test (BeforeAuthorization)' => 'rejected, 0 of 1 left, retry after 30 s'], $sections['Rate limit']);
        $this->assertSame('429', $sections['Response']['Status']);

        $this->send('GET', 'broken');
        $this->assertSame([RuntimeException::class => 'storage is down'], $this->sections()['Exceptions']);
    }

    public function testAnAcceptedLimitShowsNoRetry(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'limited', new EchoHandler(), rateLimit: self::limiter(true, 5, 2, 1, 30));

        $this->send('GET', 'limited');

        $this->assertSame('accepted, 2 of 5 left, window 1 s', $this->sections()['Rate limit']['test (BeforeAuthorization)']);
    }

    public function testCorsOff(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());

        $this->send('GET', 'users');

        $this->assertSame([
            'Setting' => 'off',
            'Request origin' => 'none',
            'Decision' => 'no Access-Control-Allow-Origin sent',
            'Access-Control-Allow-Methods' => 'POST, DELETE, PUT, PATCH, GET, OPTIONS',
        ], $this->sections()['CORS']);
    }

    public function testSecretsOfTheAuthorizationsAreMaskedEverywhere(): void
    {
        $this->enableTracy();
        $repository = new StaticTokenRepository(['session-key-1' => '*']);
        // names no default list or pattern masks, only the registered authorizations make them secret
        $this->endpoint('GET', 'query', new EchoHandler(), new QueryApiKeyAuthentication('ticket', $repository, new IpDetector()));
        $this->endpoint('GET', 'header', new EchoHandler(), new HeaderApiKeyAuthentication('X-Session', $repository, new IpDetector()));
        $this->endpoint('GET', 'cookie', new EchoHandler(), new CookieApiKeyAuthentication('sid', $repository, new IpDetector()));
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('bad session-key-1 and query-ticket-1 and theme-1');
        }));
        $_SERVER['HTTP_X_SESSION'] = 'session-key-1';

        $this->send('GET', 'echo', $this->httpRequest('GET', '/api/v1/echo?ticket=query-ticket-1', ['X-Session' => 'session-key-1', 'Cookie' => 'theme=theme-1; sid=cookie-secret-1'], ['ticket' => 'query-ticket-1']));

        $sections = $this->sections();
        $this->assertSame('GET /api/v1/echo?ticket=***', $sections['Request']['URL']);
        $this->assertSame('***', $sections['Request']['Header x-session']);
        $this->assertSame('***', $sections['Request']['Query ticket']);
        // the whole Cookie header is masked by default, so each of its values is a secret
        $this->assertSame('***', $sections['Request']['Header cookie']);
        $this->assertSame('bad *** and *** and ***', $sections['Exceptions'][RuntimeException::class]);
    }

    public function testOnlyTheMaskedCookieIsASecretWhenTheHeaderIsNot(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'cookie', new EchoHandler(), new CookieApiKeyAuthentication('sid', new StaticTokenRepository([]), new IpDetector()));
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('cookie-secret-1 theme-1');
        }));

        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/echo', ['Cookie' => 'theme=theme-1; sid=cookie-secret-1']));
        $presenter->removeMaskedLogHeader('Cookie');
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'echo']));

        $sections = $this->sections();
        $this->assertSame('theme=theme-1; sid=***', $sections['Request']['Header cookie']);
        $this->assertSame('*** theme-1', $sections['Exceptions'][RuntimeException::class]);
    }

    /**
     * Issue 207 with issue 208: the panel says which role and ACL rules an endpoint has and which of them refused the caller.
     *
     * @return iterable<string, array{bool, list<string>, string, string}> caller let in, its roles, the decision, the status
     */
    public static function aclDecisions(): iterable
    {
        yield 'every rule passes' => [true, ['editor'], 'allowed', '200'];
        yield 'the second rule refuses' => [true, ['reader'], 'denied by resource article, privilege edit', '403'];
        yield 'the first rule refuses a caller without a role' => [true, [], 'denied by resource article, privilege view', '403'];
        yield 'the caller is not let in' => [false, ['editor'], 'not checked, the caller was not let in', '401'];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('aclDecisions')]
    public function testTheAclDecision(bool $letIn, array $roles, string $decision, string $status): void
    {
        $this->enableTracy();
        $rules = [new Authorize(resource: 'article', privilege: 'view'), new Authorize(resource: 'article', privilege: 'edit')];
        $this->endpoint('GET', 'articles', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, [])), new AclAuthorization(new GivenCaller($letIn, new SimpleIdentity(7, $roles)), $rules, new NewsroomPermission()));

        $this->send('GET', 'articles');

        $sections = $this->sections();
        $this->assertSame(GivenCaller::class, $sections['Authorization']['Class']);
        $this->assertSame('resource article, privilege view | resource article, privilege edit', $sections['Authorization']['ACL rule']);
        $this->assertSame($decision, $sections['Authorization']['ACL decision']);
        $this->assertSame($status, $sections['Response']['Status']);
    }

    public function testTheRuleOfAnInnerAclAuthorizationIsNamed(): void
    {
        $this->enableTracy();
        $inner = new AclAuthorization(new GivenCaller(true, new SimpleIdentity(7, ['editor'])), [new Authorize(role: 'admin')]);
        $this->endpoint('GET', 'articles', new EchoHandler(), new AclAuthorization($inner, [new Authorize(role: 'editor')]));

        $this->send('GET', 'articles');

        $sections = $this->sections();
        $this->assertSame('role editor | role admin', $sections['Authorization']['ACL rule']);
        $this->assertSame('denied by role admin', $sections['Authorization']['ACL decision']);
    }

    public function testSecretsBehindAclRulesAreMasked(): void
    {
        $this->enableTracy();
        $resolver = new class implements IdentityResolverInterface {
            public function resolveIdentity(string $token): IIdentity
            {
                return new SimpleIdentity(7, ['editor']);
            }
        };
        // a name that only the registered authorization makes secret
        $key = new HeaderApiKeyAuthentication('X-Session', new StaticTokenRepository(['session-key-1' => '*']), new IpDetector(), $resolver);
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('bad session-key-1');
        }), new AclAuthorization($key, [new Authorize(role: 'editor')]));
        $_SERVER['HTTP_X_SESSION'] = 'session-key-1';

        $this->send('GET', 'echo', $this->httpRequest('GET', '/api/v1/echo', ['X-Session' => 'session-key-1']));

        $sections = $this->sections();
        $this->assertSame('***', $sections['Request']['Header x-session']);
        $this->assertSame('***', $sections['Authorization']['Identity']);
        $this->assertSame('bad ***', $sections['Exceptions'][RuntimeException::class]);
        $this->assertStringNotContainsString('session-key-1', $this->panel->getPanel());
    }

    public function testBearerTokenAndBasicPasswordAreMaskedWithoutTheirScheme(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('bearer-secret / basic-password / admin / Bearer bearer-secret / abc');
        }));
        $this->endpoint('GET', 'basic', new EchoHandler(), new BasicAuthentication(['admin' => 'basic-password'], $this->httpRequest('GET', '/', ['Authorization' => 'Basic ' . base64_encode('admin:basic-password')])));

        $this->send('GET', 'echo', $this->httpRequest('GET', '/api/v1/echo', ['Authorization' => 'Bearer bearer-secret', 'Proxy-Authorization' => 'Basic ' . base64_encode('admin:basic-password'), 'X-Api-Key' => 'abc']));

        $this->assertSame('*** / *** / admin / *** / abc', $this->sections()['Exceptions'][RuntimeException::class]);

        $this->send('GET', 'basic', $this->httpRequest('GET', '/api/v1/basic', ['Authorization' => 'Basic ' . base64_encode('admin:basic-password')]));

        // a user name is not a secret
        $this->assertSame('admin', $this->sections()['Authorization']['Identity']);
    }

    public function testSecretFieldsAreMaskedByTheirName(): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'login', new ClosureHandler(
            static fn (array $params): JsonApiResponse => new JsonApiResponse(200, ['user' => ['access_token' => 'issued-token', 'name' => $params['email']]]),
            [(new PostInputParam('email'))->setRequired(), (new PostInputParam('password'))->setRequired()],
        ));
        $post = ['email' => 'ada@example.com', 'password' => 'hunter22', 'clientSecret' => ['nested' => 'deep-secret']];

        $this->send('POST', 'login', $this->httpRequest('POST', '/api/v1/login', ['Content-Type' => 'application/x-www-form-urlencoded'], post: $post, body: http_build_query($post)));

        $sections = $this->sections();
        $this->assertSame(['email' => 'ada@example.com', 'password' => '***'], $sections['Params']);
        $this->assertSame('ada@example.com', $sections['Request']['Post email']);
        $this->assertSame('***', $sections['Request']['Post password']);
        $this->assertSame('***', $sections['Request']['Post clientSecret']);
        $this->assertArrayNotHasKey('Raw body', $sections['Request']);
        $this->assertStringContainsString('"access_token": "***"', $sections['Response']['Body']);
        foreach (['hunter22', 'deep-secret', 'issued-token'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->panel->getPanel());
        }
    }

    public function testMaskingModesOfTheLog(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, ['password' => 'password-value-1', 'echo' => 'password-value-1'])));

        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users', ['Authorization' => 'Bearer long-bearer-token']));
        $presenter->setLogMasking(LogMaskMode::Partial);
        $request = new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']);
        $presenter->run($request);

        $sections = $this->sections();
        $this->assertSame('Bearer long***', $sections['Request']['Header authorization']);
        $this->assertSame("{\n    \"password\": \"pass***\",\n    \"echo\": \"pass***\"\n}", $sections['Response']['Body']);

        $presenter->setLogMasking(LogMaskMode::Omit);
        $presenter->run($request);

        $sections = $this->sections();
        $this->assertArrayNotHasKey('Header authorization', $sections['Request']);
        $this->assertArrayNotHasKey('Header Set-Cookie', $sections['Response']);
        // the omitted field is gone, the same value elsewhere is still hidden
        $this->assertSame("{\n    \"echo\": \"***\"\n}", $sections['Response']['Body']);
    }

    public function testMaskingTurnedOffShowsTheValues(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());

        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users?password=shown-1', ['Authorization' => 'Bearer shown-2'], ['password' => 'shown-1']));
        $presenter->setMaskedLogHeaders([]);
        $presenter->setMaskedLogQueryParams([]);
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));

        $sections = $this->sections();
        $this->assertSame('GET /api/v1/users?password=shown-1', $sections['Request']['URL']);
        $this->assertSame('Bearer shown-2', $sections['Request']['Header authorization']);
        $this->assertSame('shown-1', $sections['Request']['Query password']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function rawBodies(): iterable
    {
        yield 'JSON' => ['application/json; charset=utf-8', '{"password":"raw-secret","a":1}', "{\n    \"password\": \"***\",\n    \"a\": 1\n}"];
        yield 'a JSON suffix' => ['Application/Merge-Patch+JSON', '{"a":"é/"}', "{\n    \"a\": \"é/\"\n}"];
        yield 'a form' => ['application/x-www-form-urlencoded', 'password=raw-secret&a=1', "{\n    \"password\": \"***\",\n    \"a\": \"1\"\n}"];
        yield 'invalid JSON' => ['application/json', '{"password":"raw-secret"', 'not shown (24 bytes of application/json)'];
        yield 'another type' => ['text/plain', 'password raw-secret', 'not shown (19 bytes of text/plain)'];
        yield 'no type' => ['', 'password', 'not shown (8 bytes of unknown type)'];
        yield 'a space before the parameters' => ['application/json ; charset=utf-8', '{"a":1}', "{\n    \"a\": 1\n}"];
        yield 'another type holding JSON' => ['text/plain', '{"a":1}', 'not shown (7 bytes of text/plain)'];
    }

    #[DataProvider('rawBodies')]
    public function testARawBodyIsShownOnlyWhenItCanBeMasked(string $contentType, string $body, string $shown): void
    {
        $this->enableTracy();
        $this->endpoint('PUT', 'users', new EchoHandler());

        $this->send('PUT', 'users', $this->httpRequest('PUT', '/api/v1/users', $contentType === '' ? [] : ['Content-Type' => $contentType], body: $body));

        $this->assertSame($shown, $this->sections()['Request']['Raw body']);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function previews(): iterable
    {
        yield 'fits exactly' => [14, "{\n    \"a\": 1\n}"];
        yield 'cut' => [13, "{\n    \"a\": 1\n… (truncated, 7 bytes)"];
        yield 'none' => [0, 'not shown (7 bytes, api.debug.bodyPreview is 0)'];
    }

    #[DataProvider('previews')]
    public function testTheBodyPreviewIsLimited(int $bytes, string $shown): void
    {
        $this->enableTracy();
        $this->panel = new ApiPanel($bytes);
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, ['a' => 1])));

        $this->send('GET', 'users');

        $this->assertSame($shown, $this->sections()['Response']['Body']);
    }

    public function testTheDefaultPreviewIsFourKilobytes(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, [str_repeat('x', 5000)])));

        $this->send('GET', 'users');

        // the body is ["xxx…"] and the pretty print adds 8 bytes of brackets, quotes and indent around the text
        $this->assertSame("[\n    \"" . str_repeat('x', 4089) . '… (truncated, 5004 bytes)', $this->sections()['Response']['Body']);
    }

    public function testBodiesOfOtherResponses(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'text', new ClosureHandler(static fn (): TextApiResponse => new TextApiResponse(200, 'password=in-text')));
        $this->endpoint('GET', 'psr', new class extends BaseHandler implements PsrHandlerInterface {
            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }

            public function handlePsr(ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                return new Response(201, ['Content-Type' => 'application/json'], '{"token":"psr-secret","made":true}');
            }
        });

        $this->send('GET', 'text');
        $this->assertSame('not shown (' . TextApiResponse::class . ')', $this->sections()['Response']['Body']);

        $this->send('GET', 'psr');
        $sections = $this->sections();
        $this->assertSame('201', $sections['Response']['Status']);
        $this->assertSame("{\n    \"token\": \"***\",\n    \"made\": true\n}", $sections['Response']['Body']);
    }

    public function testParamValuesOfAnyType(): void
    {
        $this->enableTracy();
        $object = new class {
            public string $name = 'Ada';
            protected string $level = 'high';
            private string $password = 'object-secret';
        };
        $deep = 'bottom';
        for ($i = 0; $i < 12; $i++) {
            $deep = [$deep];
        }
        $upload = new FileUpload(['name' => 'a.txt', 'size' => 3, 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK]);
        $values = [
            'object' => $object,
            'enum' => LogMaskMode::Partial,
            'unit' => RateLimitStage::AfterAuthorization,
            'date' => new DateTimeImmutable('2026-01-02T03:04:05+00:00'),
            'upload' => $upload,
            'sensitive' => new \SensitiveParameterValue('wrapped-secret'),
            'count' => 5,
            'nothing' => null,
            'token' => null,
            'deep' => $deep,
            'echo' => 'object-secret wrapped-secret',
        ];
        $inputs = [];
        foreach ($values as $key => $value) {
            $inputs[] = new class ($key, $value) extends InputParam {
                public function __construct(string $key, private readonly mixed $given)
                {
                    parent::__construct($key);
                }

                public function getValue(): mixed
                {
                    return $this->given;
                }

                public function validate(): ValidationResultInterface
                {
                    return new ValidationResult(ValidationResult::STATUS_OK);
                }
            };
        }
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, []), $inputs));

        $this->send('GET', 'users', $this->httpRequest('GET', '/api/v1/users', files: ['docs' => $upload]));

        $params = $this->sections()['Params'];
        $this->assertSame("{\n    \"name\": \"Ada\",\n    \"level\": \"high\",\n    \"password\": \"***\"\n}", $params['object']);
        $this->assertSame('partial', $params['enum']);
        $this->assertSame('AfterAuthorization', $params['unit']);
        $this->assertSame('2026-01-02T03:04:05+00:00', $params['date']);
        $this->assertSame('a.txt (3 bytes)', $params['upload']);
        $this->assertSame('***', $params['sensitive']);
        $this->assertSame('5', $params['count']);
        $this->assertSame('null', $params['nothing']);
        $this->assertSame('null', $params['token']);
        // ten levels are shown, the rest is cut
        $this->assertSame(9, substr_count($params['deep'], '['));
        $this->assertStringContainsString('"…"', $params['deep']);
        $this->assertStringNotContainsString('bottom', $params['deep']);
        $this->assertSame('*** ***', $params['echo']);
        $this->assertSame('a.txt (3 bytes)', $this->sections()['Request']['File docs']);
    }

    public function testNestedUploadsAreListed(): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'users', new EchoHandler());
        $upload = new FileUpload(['name' => 'b.txt', 'size' => 4, 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK]);

        $this->send('POST', 'users', $this->httpRequest('POST', '/api/v1/users', files: ['docs' => ['first' => $upload]]));

        $this->assertSame('b.txt (4 bytes)', $this->sections()['Request']['File docs[first]']);
    }

    public function testTheUrlIsTakenFromTheRequestWithoutAServerUri(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());
        $request = $this->httpRequest('GET', '/api/v1/users?password=url-secret&status=ok', query: ['password' => 'url-secret', 'status' => 'ok']);
        unset($_SERVER['REQUEST_URI']);

        $this->send('GET', 'users', $request);

        $this->assertSame('GET /api/v1/users?password=***&status=ok', $this->sections()['Request']['URL']);
        $this->assertStringStartsWith('API GET /api/v1/users 200 · ', $this->tab());
    }

    public function testTheLastRequestIsShownAndThePanelRegistersOnce(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'first', new EchoHandler());
        $this->endpoint('GET', 'second', new EchoHandler());

        $this->send('GET', 'first');
        $this->send('GET', 'second');

        $this->assertSame($this->panel, Debugger::getBar()->getPanel(ApiPanel::class));
        $this->assertSame('GET v1/second', $this->sections()['Endpoint']['Match']);
        $file = $this->logDirectory . '/bluescreen.html';
        Debugger::getBlueScreen()->renderToFile(new RuntimeException('x'), $file);
        $html = (string) file_get_contents($file);
        // one section of the blue screen, showing the last request only
        $this->assertSame(1, substr_count($html, '<h2>Endpoint</h2>'));
        $this->assertStringContainsString('GET v1/second', $html);
        $this->assertStringNotContainsString('GET v1/first', $html);
    }

    public function testAnExceptionThatLeavesThePipelineKeepsWhatWasTraced(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());
        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users'));
        $presenter->addMiddleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): \Psr\Http\Message\ResponseInterface
            {
                throw new RuntimeException('middleware');
            }
        });

        try {
            $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));
            $this->fail('the middleware throws');
        } catch (RuntimeException) {
        }

        $this->assertSame('API GET /api/v1/users', $this->tab());
        $sections = $this->sections();
        $this->assertSame('GET v1/users', $sections['Endpoint']['Match']);
        $this->assertSame([], $sections['Response']);
        $this->assertSame([], $sections['Timing']);
    }

    public function testThePreviewIsNotCutInsideACharacter(): void
    {
        $this->enableTracy();
        $this->panel = new ApiPanel(8);
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, ['é/é'])));

        $this->send('GET', 'users');

        // the eighth byte is the first half of "é"; the response is sent as ["é/é"], 9 bytes
        $this->assertSame("[\n    \"… (truncated, 9 bytes)", $this->sections()['Response']['Body']);
    }

    public function testAPayloadJsonCannotHoldShowsNoBody(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, ['ratio' => INF])));

        $this->send('GET', 'users');

        $sections = $this->sections();
        $this->assertSame('200', $sections['Response']['Status']);
        $this->assertArrayNotHasKey('Body', $sections['Response']);
    }

    public function testNamesMadeOfDigitsAreShown(): void
    {
        $this->enableTracy();
        $traced = null;
        $this->endpoint('GET', 'numbered', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, []), [new GetInputParam('7')]));
        $this->endpoint('POST', 'users', $this->tracing($traced));
        $upload = new FileUpload(['name' => 'c.txt', 'size' => 2, 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK]);

        $this->send('POST', 'users', $this->httpRequest('POST', '/api/v1/users?7=seven', ['456' => 'from the request'], [7 => 'seven'], files: [0 => ['first' => $upload], 1 => $upload]));

        // a header the application sent with header('123: ...'), which the command line does not keep
        $this->assertInstanceOf(RequestTrace::class, $traced);
        new \ReflectionProperty(RequestTrace::class, 'responseHeaders')->setValue($traced, [123 => 'from the response']);

        $sections = $this->sections();
        $this->assertSame('seven', $sections['Request']['Query 7']);
        $this->assertSame('from the request', $sections['Request']['Header 456']);
        $this->assertSame('c.txt (2 bytes)', $sections['Request']['File 0[first]']);
        $this->assertSame('c.txt (2 bytes)', $sections['Request']['File 1']);
        $this->assertSame('from the response', $sections['Response']['Header 123']);

        $this->send('GET', 'numbered', $this->httpRequest('GET', '/api/v1/numbered?7=seven', query: [7 => 'seven']));
        $this->assertSame(['7' => 'seven'], $this->sections()['Params']);
    }

    public function testEveryUploadOfEveryGroupIsListed(): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'users', new EchoHandler());
        $upload = new FileUpload(['name' => 'b.txt', 'size' => 4, 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK]);

        $this->send('POST', 'users', $this->httpRequest('POST', '/api/v1/users', files: ['docs' => ['a' => $upload, 'b' => $upload], 'more' => ['c' => $upload]]));

        $this->assertSame(['File docs[a]', 'File docs[b]', 'File more[c]'], array_values(preg_grep('~^File ~', array_keys($this->sections()['Request'])) ?: []));
    }

    public function testEveryExceptionIsShown(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new ClosureHandler(static function (): never {
            static $calls = 0;
            throw new RuntimeException('call ' . ++$calls);
        }));
        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users'));
        $presenter->addMiddleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): \Psr\Http\Message\ResponseInterface
            {
                // a middleware of the project that tries once more
                $handler->handle($request);
                return $handler->handle($request);
            }
        });

        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));

        $this->assertSame([RuntimeException::class => 'call 1 | call 2'], $this->sections()['Exceptions']);
    }

    public function testTheMessageAboutASecretParamIsNotASecret(): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'login', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, []), [(new PostInputParam('password'))->setRequired()]));

        $this->send('POST', 'login', $this->httpRequest('POST', '/api/v1/login'));

        $this->assertSame(['password' => "[\n    \"Field is required\"\n]"], $this->sections()['Validation errors']);
    }

    public function testASecretInThePathIsMaskedInTheTabAndOnTheBlueScreen(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'reset-token-1', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, [])));

        $this->send('GET', 'reset-token-1', $this->httpRequest('GET', '/api/v1/reset-token-1', ['Authorization' => 'Bearer reset-token-1']));

        // the tab and the blue screen are each read before the panel
        $this->assertStringStartsWith('API GET /api/v1/*** 200 · ', $this->tab());

        $this->send('GET', 'reset-token-1', $this->httpRequest('GET', '/api/v1/reset-token-1', ['Authorization' => 'Bearer reset-token-1']));
        $file = $this->logDirectory . '/bluescreen.html';
        Debugger::getBlueScreen()->renderToFile(new RuntimeException('outer', 0, new RuntimeException('inner')), $file);
        $html = (string) file_get_contents($file);

        // one section for an exception with a previous one
        $this->assertSame(1, substr_count($html, '<h2>Endpoint</h2>'));
        $section = substr($html, (int) strpos($html, '<h2>Endpoint</h2>'), (int) strpos($html, '<h2>Response</h2>') - (int) strpos($html, '<h2>Endpoint</h2>'));
        $this->assertStringContainsString('GET /api/v1/***', $section);
        $this->assertStringNotContainsString('GET /api/v1/reset-token-1', $section);
    }

    public function testFieldsNamedAsAnAuthorizationHeaderAreSecrets(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'header', new EchoHandler(), new HeaderApiKeyAuthentication('X-Session', new StaticTokenRepository([]), new IpDetector()));
        $this->endpoint('PUT', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('got field-secret-1');
        }));

        $this->send('PUT', 'echo', $this->httpRequest('PUT', '/api/v1/echo', ['Content-Type' => 'application/json'], body: '{"x-session":"field-secret-1","nested":{"x-session":"abc"}}'));

        $sections = $this->sections();
        // "abc" is too short to be looked for elsewhere, its name alone masks it
        $this->assertSame("{\n    \"x-session\": \"***\",\n    \"nested\": {\n        \"x-session\": \"***\"\n    }\n}", $sections['Request']['Raw body']);
        $this->assertSame('got ***', $sections['Exceptions'][RuntimeException::class]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function postedSecrets(): iterable
    {
        yield 'JSON' => ['application/json', '{"password":"posted-secret"}'];
        yield 'multipart, which leaves no raw body' => ['multipart/form-data; boundary=x', ''];
    }

    #[DataProvider('postedSecrets')]
    public function testAPostedSecretIsMaskedWhereItIsEchoed(string $contentType, string $body): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('wrong password posted-secret');
        }));

        $this->send('POST', 'echo', $this->httpRequest('POST', '/api/v1/echo', ['Content-Type' => $contentType], post: $body === '' ? ['password' => 'posted-secret'] : [], body: $body));

        $this->assertSame('wrong password ***', $this->sections()['Exceptions'][RuntimeException::class]);
    }

    public function testASecretThatJsonEscapesIsMaskedInsideABody(): void
    {
        $this->enableTracy();
        $this->endpoint('POST', 'echo', new ClosureHandler(static fn (): JsonApiResponse => new JsonApiResponse(200, ['echo' => 'pa"ss\\word'])));

        $this->send('POST', 'echo', $this->httpRequest('POST', '/api/v1/echo', ['Content-Type' => 'application/x-www-form-urlencoded'], post: ['password' => 'pa"ss\\word']));

        $this->assertSame("{\n    \"echo\": \"***\"\n}", $this->sections()['Response']['Body']);
    }

    public function testASecretOfFourCharactersIsLookedForElsewhere(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('pin 4821, code 482');
        }));

        $this->send('GET', 'echo', $this->httpRequest('GET', '/api/v1/echo?password=4821&token=482', query: ['password' => '4821', 'token' => '482']));

        $this->assertSame('pin ***, code 482', $this->sections()['Exceptions'][RuntimeException::class]);
    }

    public function testHeaderSecretsAfterTheCookieAndOfSpecialShapes(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('after-cookie-secret / pass:word / alpha1111 beta2222 / beta2222 gamma3333');
        }));

        $this->send('GET', 'echo', $this->httpRequest('GET', '/api/v1/echo', [
            'Cookie' => 'theme=dark',
            'Authorization' => 'Bearer after-cookie-secret',
            'Proxy-Authorization' => 'Basic ' . base64_encode('admin:pass:word'),
            'X-Api-Key' => 'alpha1111 beta2222 gamma3333',
        ]));

        // a password may hold a colon; three words are one secret, not a scheme and its token
        $this->assertSame('*** / *** / alpha1111 beta2222 / beta2222 gamma3333', $this->sections()['Exceptions'][RuntimeException::class]);
    }

    public function testATokenTheServerKeepsOutOfTheHeadersIsMasked(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler(), new BearerTokenAuthorization(new StaticTokenRepository(['server-token' => '*']), new IpDetector()));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer server-token';

        $this->send('GET', 'users');

        $this->assertSame('***', $this->sections()['Authorization']['Identity']);
    }

    public function testCookieValuesAreTakenAsTheClientSentThem(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'cookie', new EchoHandler(), new CookieApiKeyAuthentication('sid', new StaticTokenRepository([]), new IpDetector()));
        $this->endpoint('GET', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('cookie=secret-1 dark-theme');
        }));

        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/echo', ['Cookie' => 'sid=cookie=secret-1 ; theme=dark-theme']));
        $presenter->removeMaskedLogHeader('Cookie');
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'echo']));

        $this->assertSame('*** dark-theme', $this->sections()['Exceptions'][RuntimeException::class]);
    }

    public function testSecretFieldsAreLookedForTenLevelsDeep(): void
    {
        $this->enableTracy();
        $this->endpoint('PUT', 'echo', new ClosureHandler(static function (): never {
            throw new RuntimeException('tenth-level eleventh-level');
        }));
        $nested = static function (int $levels, string $secret): array {
            $value = ['password' => $secret];
            for ($i = 1; $i < $levels; $i++) {
                $value = ['a' => $value];
            }
            return $value;
        };

        $body = (string) json_encode(['x' => $nested(9, 'tenth-level'), 'y' => $nested(10, 'eleventh-level')]);
        $this->send('PUT', 'echo', $this->httpRequest('PUT', '/api/v1/echo', ['Content-Type' => 'application/json'], body: $body));

        $this->assertSame('*** eleventh-level', $this->sections()['Exceptions'][RuntimeException::class]);
    }

    public function testInvalidUtf8IsReplaced(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'users', new EchoHandler());

        $this->send('GET', 'users', $this->httpRequest('GET', '/api/v1/users', query: ['list' => ["a\xB1b"]]));

        $this->assertSame("[\n    \"a\u{FFFD}b\"\n]", $this->sections()['Request']['Query list']);
    }

    public function testTheOutputConfiguratorFollowsTheModeOfTracy(): void
    {
        $this->enableTracy();
        $configurator = new DebuggerConfigurator();

        $this->assertTrue($configurator->validateSchema());
        $this->assertTrue($configurator->showErrorDetail());

        Debugger::$productionMode = Debugger::Production;

        $this->assertFalse($configurator->validateSchema());
        $this->assertFalse($configurator->showErrorDetail());
    }

    public function testAPhaseIsOverWhenTheNextOneStarts(): void
    {
        $this->enableTracy();
        $seen = new \ArrayObject();
        $this->endpoint('GET', 'users', new ClosureHandler(static function () use ($seen): JsonApiResponse {
            $trace = $seen['trace'];
            Assert::assertInstanceOf(RequestTrace::class, $trace);
            $seen['handler'] = array_keys($trace->timings);
            return new JsonApiResponse(200, []);
        }));
        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/users'));
        // the output is checked right after the handler, by the configurator the presenter is given
        $presenter->outputConfigurator = new readonly class ($seen) implements ConfiguratorInterface {
            /** @param \ArrayObject<string, mixed> $seen */
            public function __construct(private \ArrayObject $seen)
            {
            }

            public function validateSchema(): bool
            {
                $trace = $this->seen['trace'];
                Assert::assertInstanceOf(RequestTrace::class, $trace);
                $this->seen['output'] = array_keys($trace->timings);
                return false;
            }

            public function showErrorDetail(): bool
            {
                return false;
            }
        };
        $presenter->addMiddleware(new readonly class ($seen) implements MiddlewareInterface {
            /** @param \ArrayObject<string, mixed> $seen */
            public function __construct(private \ArrayObject $seen)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): \Psr\Http\Message\ResponseInterface
            {
                $this->seen['trace'] = RequestTrace::of($request);
                return $handler->handle($request);
            }
        });

        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users']));

        $this->assertSame(['params', 'authorization'], $seen['handler']);
        $this->assertSame(['params', 'authorization', 'handler'], $seen['output']);
    }

    /**
     * @return iterable<string, array{string, list<string>}> endpoint and the phases that are over when its answer is on the way back
     */
    public static function finishedPhases(): iterable
    {
        yield 'a handler' => ['users', ['params', 'authorization', 'handler', 'output']];
        yield 'a PSR handler' => ['psr', ['params', 'authorization', 'handler']];
        yield 'a handler that throws' => ['boom', ['params', 'authorization', 'handler']];
        yield 'a refused authorization' => ['refused', ['params', 'authorization']];
        yield 'an authorization that throws' => ['broken', ['params', 'authorization']];
        yield 'an identity that throws' => ['anonymous', ['params', 'authorization']];
    }

    /**
     * @param list<string> $phases
     */
    #[DataProvider('finishedPhases')]
    public function testEveryPhaseEndsWithItsOwnWork(string $package, array $phases): void
    {
        $this->enableTracy();
        $traced = null;
        $this->endpoint('GET', 'users', new EchoHandler());
        $this->endpoint('GET', 'psr', $this->tracing($traced));
        $this->endpoint('GET', 'boom', new ClosureHandler(static function (): never {
            throw new RuntimeException('boom');
        }));
        $this->endpoint('GET', 'refused', new EchoHandler(), new BearerTokenAuthorization(new StaticTokenRepository([]), new IpDetector()));
        $this->endpoint('GET', 'broken', new EchoHandler(), new class implements ApiAuthorizationInterface {
            public function authorized(): bool
            {
                throw new RuntimeException('database is down');
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }
        });
        $this->endpoint('GET', 'anonymous', new EchoHandler(), new class implements ApiAuthorizationInterface, AuthorizationIdentityInterface {
            public function authorized(): bool
            {
                return true;
            }

            public function getErrorMessage(): ?string
            {
                return null;
            }

            public function getIdentity(): ?string
            {
                throw new RuntimeException('no identity');
            }
        });
        $seen = new \ArrayObject();
        $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/' . $package . '?status=ok', query: ['status' => 'ok']));
        $presenter->addMiddleware(new readonly class ($seen) implements MiddlewareInterface {
            /** @param \ArrayObject<string, mixed> $seen */
            public function __construct(private \ArrayObject $seen)
            {
            }

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): \Psr\Http\Message\ResponseInterface
            {
                $response = $handler->handle($request);
                // the request is not finished yet, only a phase that ended itself has a time
                $this->seen['phases'] = array_keys(RequestTrace::of($request)->timings ?? []);
                return $response;
            }
        });

        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => $package]));

        $this->assertSame($phases, $seen['phases']);
    }

    public function testABodyIsShownTenLevelsDeep(): void
    {
        $this->enableTracy();
        $this->endpoint('PUT', 'users', new EchoHandler());
        $body = str_repeat('[', 11) . '"bottom"' . str_repeat(']', 11);

        $this->send('PUT', 'users', $this->httpRequest('PUT', '/api/v1/users', ['Content-Type' => 'application/json'], body: $body));

        $shown = $this->sections()['Request']['Raw body'];
        $this->assertSame(10, substr_count($shown, '['));
        $this->assertStringContainsString('"…"', $shown);
    }

    public function testTimesAreShownWithOneDecimalBelowTenMilliseconds(): void
    {
        $this->enableTracy();
        $traced = null;
        $this->endpoint('GET', 'users', $this->tracing($traced));
        $this->send('GET', 'users');

        // measured times differ from run to run, so known ones are put in their place
        $this->assertInstanceOf(RequestTrace::class, $traced);
        new \ReflectionProperty(RequestTrace::class, 'timings')->setValue($traced, ['params' => 9.94, 'authorization' => 10.0, 'handler' => 25.4]);
        new \ReflectionProperty(RequestTrace::class, 'duration')->setValue($traced, 1234.4);

        $this->assertSame(['Params' => '9.9 ms', 'Authorization' => '10 ms', 'Handler' => '25 ms', 'Total' => '1 234 ms'], $this->sections()['Timing']);
    }

    public function testAHandlerThatAnswers304ShowsNoBodyAndEveryPhase(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'articles', new class extends BaseHandler {
            public function handle(array $params): ResponseInterface
            {
                return $this->notModified(etag: 'v1', lastModified: new DateTimeImmutable('2026-12-01 10:00:00 UTC'), cacheControl: CacheControl::public()->maxAge(60)) ?? new JsonApiResponse(200, ['title' => 'full']);
            }
        });

        $this->send('GET', 'articles', $this->httpRequest('GET', '/api/v1/articles', ['If-None-Match' => '"v1"']));

        $sections = $this->sections();
        $this->assertSame('304', $sections['Response']['Status']);
        $this->assertSame('"v1"', $sections['Response']['Header ETag']);
        $this->assertSame('Tue, 01 Dec 2026 10:00:00 GMT', $sections['Response']['Header Last-Modified']);
        $this->assertSame('public, max-age=60', $sections['Response']['Header Cache-Control']);
        $this->assertArrayNotHasKey('Body', $sections['Response']);
        $this->assertSame(['Params', 'Authorization', 'Handler', 'Output', 'Total'], array_keys($sections['Timing']));
        $this->assertMatchesRegularExpression('~^API GET /api/v1/articles 304 · ~', $this->tab());
    }

    public function testTheCachingHeadersOfTheResponseReplaceThoseOfAPhpSession(): void
    {
        $trace = new RequestTrace(new ServerRequest('GET', '/api/v1/articles'));
        // what a PHP session makes Nette hold before the response is sent
        $session = ['Cache-Control' => 'no-store, no-cache, must-revalidate', 'Pragma' => 'no-cache', 'Expires' => 'Thu, 19 Nov 1981 08:52:00 GMT'];

        $trace->finish(new Response(304), $session, (new NotModifiedResponse())->withETag('v1')->withCacheControl(CacheControl::public()->maxAge(60)));

        $this->assertSame(['ETag' => '"v1"', 'Cache-Control' => 'public, max-age=60'], $trace->responseHeaders);
    }

    public function testTheETagOfTheLibraryAnswers304WhenTheClientHasIt(): void
    {
        $this->enableTracy();
        $this->endpoint('GET', 'articles', new ClosureHandler(static fn (array $params): JsonApiResponse => new JsonApiResponse(200, ['title' => 'full'])));
        $run = function (array $headers): array {
            $presenter = $this->presenter($this->httpRequest('GET', '/api/v1/articles', $headers));
            $presenter->setCaching(new CachingConfig(autoETag: true));
            $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'articles']));

            return $this->sections()['Response'];
        };

        $first = $run([]);
        $this->assertSame('200', $first['Status']);
        $this->assertMatchesRegularExpression('~^"[0-9a-f]{64}"$~', $first['Header ETag']);
        $this->assertSame("{\n    \"title\": \"full\"\n}", $first['Body']);

        $second = $run(['If-None-Match' => $first['Header ETag']]);
        $this->assertSame('304', $second['Status']);
        $this->assertSame($first['Header ETag'], $second['Header ETag']);
        $this->assertArrayNotHasKey('Body', $second);
    }

    public function testAFailedIfMatchShows412WithItsAnswer(): void
    {
        $this->enableTracy();
        $this->endpoint('PUT', 'articles', new class extends BaseHandler {
            public function handle(array $params): ResponseInterface
            {
                return $this->preconditionFailed('v2') ?? new JsonApiResponse(200, ['saved' => true]);
            }
        });

        $this->send('PUT', 'articles', $this->httpRequest('PUT', '/api/v1/articles', ['If-Match' => '"v1"']));

        $response = $this->sections()['Response'];
        $this->assertSame('412', $response['Status']);
        $this->assertSame("{\n    \"status\": \"error\",\n    \"message\": \"precondition failed\"\n}", $response['Body']);
        $this->assertMatchesRegularExpression('~^API PUT /api/v1/articles 412 · ~', $this->tab());
    }

    /**
     * @return iterable<string, array{bool|null, bool}>
     */
    public static function inactive(): iterable
    {
        yield 'Tracy not enabled' => [null, true];
        // literals, as a data provider runs also where Tracy is not installed: true is Debugger::Production
        yield 'production mode' => [true, true];
        yield 'no Tracy Bar' => [false, false];
    }

    #[DataProvider('inactive')]
    public function testNothingIsTracedWhenThereIsNoBar(?bool $mode, bool $showBar): void
    {
        Debugger::$productionMode = Debugger::Development;
        if ($mode !== null) {
            $this->enableTracy($mode);
        }
        Debugger::$showBar = $showBar;
        $traced = null;
        $this->endpoint('GET', 'users', new class ($traced) extends BaseHandler implements PsrHandlerInterface {
            public function __construct(private mixed &$traced)
            {
                parent::__construct();
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }

            public function handlePsr(ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                $this->traced = [$request->getAttribute(RequestAttributes::TRACE), RequestTrace::of($request)];
                return new Response(200);
            }
        });

        $this->send('GET', 'users');

        $this->assertSame([null, null], $traced);
        $this->assertSame('', $this->panel->getTab());
        $this->assertSame('', $this->panel->getPanel());
        $this->assertNull(Debugger::getBar()->getPanel(ApiPanel::class));
    }

    /**
     * A handler that hands the test the trace of its request
     */
    private function tracing(?RequestTrace &$traced): ApiHandlerInterface
    {
        return new class ($traced) extends BaseHandler implements PsrHandlerInterface {
            public function __construct(private ?RequestTrace &$traced)
            {
                parent::__construct();
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }

            public function handlePsr(ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                $this->traced = RequestTrace::of($request);
                return new Response(200);
            }
        };
    }

    private static function limiter(bool $accepted, int $limit, int $remaining, int $window, ?int $retryAfter): RateLimiterInterface
    {
        return new readonly class (new RateLimitResult($accepted, $limit, $remaining, $window, null, $retryAfter, 'test')) implements RateLimiterInterface {
            public function __construct(private RateLimitResult $result)
            {
            }

            public function consume(RateLimitContext $context, int $cost = 1): array
            {
                return [$this->result];
            }
        };
    }
}
