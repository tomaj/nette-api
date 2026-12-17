<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Tomaj\NetteApi\Test\DI\Fixtures\PlainAuthorization;
use Tomaj\NetteApi\Test\DI\Fixtures\IdentityAuthorization;
use Tomaj\NetteApi\Test\DI\Fixtures\FakeRedisClient;
use Nette\Application\IResponse;
use Nette\Application\Request;
use Nette\Caching\Storages\MemoryStorage;
use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use Nette\Http\IRequest;
use Nette\Http\Response as HttpResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\DI\EndpointDefinition;
use Tomaj\NetteApi\DI\NetteApiExtension;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyStorageInterface;
use Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\Storage\NetteCacheIdempotencyStorage;
use Tomaj\NetteApi\Idempotency\Storage\RedisIdempotencyStorage;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Psr\PsrApiResponse;
use Tomaj\NetteApi\Test\DI\Fixtures\CountingHandler;
use Tomaj\NetteApi\Test\DI\Fixtures\DownRedisClient;
use Tomaj\NetteApi\Test\Error\LogDirectory;

/**
 * Issue #201 in neon and attributes: api.idempotency, api.defaults.idempotency, the idempotency of an endpoint and #[Idempotent]
 */
final class IdempotencyExtensionTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    private const string ECHO = EchoHandler::class;

    /** @var array<mixed> */
    private array $server;

    #[\Override]
    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->setUpLogDirectory();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $this->tearDownLogDirectory();
    }

    /** {handler} in the neon is replaced with EchoHandler */
    private static function neon(string $neon): string
    {
        return str_replace('{handler}', self::ECHO, $neon);
    }

    /**
     * What each endpoint does with the header: null ignores it, otherwise [ttl, required, lockTtl]
     *
     * @return array<string, array{int, bool, int}|null>
     */
    private static function policies(Container $container): array
    {
        $policies = [];
        foreach ($container->getByType(ApiDecider::class)->getApis() as $api) {
            $policy = $api->getIdempotency();
            $policies[$api->getEndpoint()->getMethod() . ' ' . $api->getEndpoint()->getUrl()] = $policy === null ? null : [$policy->ttl, $policy->required, $policy->lockTtl];
        }
        return $policies;
    }

    private static function presenter(Container $container): ApiPresenter
    {
        $presenter = $container->getService('api.presenter');
        self::assertInstanceOf(ApiPresenter::class, $presenter);
        return $presenter;
    }

    /**
     * The storage the presenter was given, null when it was given none
     */
    private static function storage(Container $container): ?IdempotencyStorageInterface
    {
        $storage = new ReflectionProperty(ApiPresenter::class, 'idempotencyStorage')->getValue(self::presenter($container));
        return $storage instanceof \Closure ? $storage() : null;
    }

    public function testWithoutTheKeysNoEndpointReadsTheHeader(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            api:
                endpoints:
                    - {method: POST, version: 1, package: payments, action: create, handler: {handler}}
                    - {method: PATCH, version: 1, package: payments, action: update, handler: {handler}}
            NEON));

        $this->assertSame(['POST v1/payments/create' => null, 'PATCH v1/payments/update' => null], self::policies($container));
        $this->assertNull(self::storage($container), 'no storage is registered, so no cache service is needed');
        $this->assertFalse($container->hasService('api.idempotency.storage'));
    }

    public function testTheDefaultTurnsItOnForPostAndPatch(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            api:
                idempotency: {storage: memory}
                defaults: {idempotency: true}
                endpoints:
                    - {method: GET, version: 1, package: payments, handler: {handler}}
                    - {method: POST, version: 1, package: payments, action: create, handler: {handler}}
                    - {method: PATCH, version: 1, package: payments, action: update, handler: {handler}}
                    - {method: PUT, version: 1, package: payments, action: replace, handler: {handler}}
                    - {method: DELETE, version: 1, package: payments, action: delete, handler: {handler}}
                    - {method: POST, version: 1, package: notes, action: create, handler: {handler}, idempotency: false}
            NEON));

        $day = 24 * 3600;
        $this->assertSame([
            'GET v1/payments/' => null,
            'POST v1/payments/create' => [$day, false, 300],
            'PATCH v1/payments/update' => [$day, false, 300],
            'PUT v1/payments/replace' => null,
            'DELETE v1/payments/delete' => null,
            'POST v1/notes/create' => null,
        ], self::policies($container));
        $this->assertInstanceOf(InMemoryIdempotencyStorage::class, self::storage($container));
    }

    public function testMethodsReplaceTheDefaultOnes(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            api:
                idempotency: {storage: memory, methods: [put, DELETE]}
                defaults: {idempotency: true}
                endpoints:
                    - {method: POST, version: 1, package: payments, action: create, handler: {handler}}
                    - {method: PUT, version: 1, package: payments, action: replace, handler: {handler}}
                    - {method: DELETE, version: 1, package: payments, action: delete, handler: {handler}}
                    - {method: PUT, version: 1, package: notes, action: replace, handler: {handler}, idempotency: true}
            NEON));

        $this->assertSame([
            'POST v1/payments/create' => null,
            'PUT v1/payments/replace' => [86400, false, 300],
            'DELETE v1/payments/delete' => [86400, false, 300],
            'PUT v1/notes/replace' => [86400, false, 300],
        ], self::policies($container), 'POST is not in the list any more, and the case of a method does not matter');
    }

    public function testAnEndpointHasItsOwnTtlAndRequired(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            api:
                idempotency: {storage: memory, ttl: 2 days, lockTtl: 30 seconds, required: true}
                endpoints:
                    - {method: POST, version: 1, package: a, handler: {handler}, idempotency: true}
                    - {method: POST, version: 1, package: b, handler: {handler}, idempotency: {ttl: 1 hour, required: false}}
                    - {method: POST, version: 1, package: c, handler: {handler}, idempotency: {ttl: 90}}
                    - {method: POST, version: 1, package: d, handler: {handler}, idempotency: {required: false}}
                    - {method: POST, version: 1, package: e, handler: {handler}, idempotency: {}}
                    - {method: POST, version: 1, package: f, handler: {handler}}
            NEON));

        $this->assertSame([
            'POST v1/a/' => [172800, true, 30],
            'POST v1/b/' => [3600, false, 30],
            'POST v1/c/' => [90, true, 30],
            'POST v1/d/' => [172800, false, 30],
            'POST v1/e/' => [172800, true, 30],
            'POST v1/f/' => null,
        ], self::policies($container), 'what an endpoint leaves out comes from api.idempotency; without the default the other endpoints stay off');
    }

    public function testAttributesTurnItOnPerHandlerClass(): void
    {
        $neon = <<<NEON
            api:
                idempotency: {storage: memory}
                defaults: {idempotency: %s}
                discovery:
                    paths: [%s]
            NEON;
        $expected = [
            'POST v1/notes/create' => null,
            'GET v1/orders/' => null,
            'POST v1/orders/create' => null,
            'POST v1/payments/create' => [86400, false, 300],
            'PATCH v1/payments/update' => [86400, false, 300],
            'POST v1/refunds/create' => [3600, true, 300],
        ];

        $policies = self::policies(ContainerFactory::create(sprintf($neon, 'false', __DIR__ . '/Discovery/Idempotent')));
        ksort($policies);
        ksort($expected);
        $this->assertSame($expected, $policies, '#[Idempotent] covers every route of its class');

        $policies = self::policies(ContainerFactory::create(sprintf($neon, 'true', __DIR__ . '/Discovery/Idempotent')));
        ksort($policies);
        $expected['POST v1/orders/create'] = [86400, false, 300];
        ksort($expected);
        $this->assertSame($expected, $policies, 'with the default on, #[Idempotent(false)] keeps a class out and a class without the attribute follows the default');
    }

    public function testAnotherExtensionAddsAnIdempotentEndpoint(): void
    {
        $extension = new NetteApiExtension();
        $extension->addEndpoint(new EndpointDefinition('POST', 3, 'extra', null, self::ECHO, null, null, 'a test', idempotency: ['ttl' => '10 minutes']));
        $extension->addEndpoint(new EndpointDefinition('POST', 3, 'plain', null, self::ECHO, null, null, 'a test'));

        $container = ContainerFactory::create("api:\n    idempotency: {storage: memory}", $extension);

        $this->assertSame(['POST v3/extra/' => [600, false, 300], 'POST v3/plain/' => null], self::policies($container));
    }

    public function testCacheIsTheDefaultStorageWithItsLocksInTheTempDir(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            parameters:
                tempDir: /app/temp
            services:
                - Nette\Caching\Storages\MemoryStorage
            api:
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}
            NEON));

        $storage = self::storage($container);
        $this->assertInstanceOf(NetteCacheIdempotencyStorage::class, $storage);
        $this->assertSame('/app/temp/nette-api-idempotency', new ReflectionProperty(NetteCacheIdempotencyStorage::class, 'lockDirectory')->getValue($storage));
        $cache = new ReflectionProperty(NetteCacheIdempotencyStorage::class, 'cache')->getValue($storage);
        $this->assertSame($container->getByType(MemoryStorage::class), $cache->getStorage(), 'the keys are in the cache storage of the application');
        $this->assertNull($container->getByType(IdempotencyStorageInterface::class, false), 'the storage is not autowired into the services of the application');
    }

    public function testRedisStorageWithTheClientAndThePrefix(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            services:
                redis: Tomaj\NetteApi\Test\DI\Fixtures\FakeRedisClient
            api:
                idempotency: {storage: redis, redis: @redis, prefix: 'app:'}
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}
            NEON));
        $storage = self::storage($container);
        $this->assertInstanceOf(RedisIdempotencyStorage::class, $storage);
        $this->assertSame('app:', new ReflectionProperty(RedisIdempotencyStorage::class, 'prefix')->getValue($storage));
        $this->assertSame($container->getService('redis'), new ReflectionProperty(RedisIdempotencyStorage::class, 'client')->getValue($storage));

        $container = ContainerFactory::create(self::neon(<<<'NEON'
            api:
                idempotency: {storage: redis, redis: \Tomaj\NetteApi\Test\DI\Fixtures\FakeRedisClient}
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}
            NEON));
        $storage = self::storage($container);
        $this->assertInstanceOf(RedisIdempotencyStorage::class, $storage);
        $this->assertSame('nette-api:idempotency:', new ReflectionProperty(RedisIdempotencyStorage::class, 'prefix')->getValue($storage));
    }

    public function testRedisIsConnectedOnTheFirstRequestWithAKey(): void
    {
        DownRedisClient::$connections = 0;
        $container = ContainerFactory::create(self::neon(<<<NEON
            services:
                redis:
                    factory: Tomaj\NetteApi\Test\DI\Fixtures\DownRedisClient
                    setup:
                        - connect()
            api:
                idempotency: {storage: redis, redis: @redis}
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}
            NEON));

        $presenter = self::presenter($container);
        $container->getByType(ApiDecider::class)->getApis();
        $this->assertSame(0, DownRedisClient::$connections, 'the presenter and the endpoints are created without Redis');
        $this->assertFalse($container->isCreated('api.idempotency.storage'));

        $storage = new ReflectionProperty(ApiPresenter::class, 'idempotencyStorage')->getValue($presenter);
        $this->assertInstanceOf(\Closure::class, $storage);
        try {
            $storage();
            $this->fail('Redis is down');
        } catch (\RuntimeException $e) {
            $this->assertSame('Connection refused', $e->getMessage());
        }
        $this->assertSame(1, DownRedisClient::$connections);
    }

    /**
     * @return iterable<string, array{string, string, class-string<IdempotencyStorageInterface>}>
     */
    public static function ownStorages(): iterable
    {
        $memory = InMemoryIdempotencyStorage::class;
        yield 'a class' => ['', "idempotency: {storage: $memory}", $memory];
        yield 'a statement' => ['', "idempotency: {storage: $memory()}", $memory];
        yield 'a service' => ["services:\n    keys: $memory\n", 'idempotency: {storage: @keys}', $memory];
        yield 'one of two services' => ["services:\n    keys: $memory\n    other: $memory\n", 'idempotency: {storage: @other}', $memory];
    }

    #[DataProvider('ownStorages')]
    public function testOwnStorage(string $services, string $idempotency, string $class): void
    {
        $container = ContainerFactory::create(self::neon($services . "api:\n    $idempotency\n    endpoints:\n        - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}\n"));

        $storage = self::storage($container);
        $this->assertInstanceOf($class, $storage);
        if (str_contains($idempotency, '@')) {
            $this->assertSame($container->getService(substr($idempotency, strpos($idempotency, '@') + 1, -1)), $storage);
        }
    }

    public function testTheStorageServiceOfTheApplicationIsUsedWithoutTheStorageKey(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            services:
                keys: Tomaj\NetteApi\Idempotency\Storage\InMemoryIdempotencyStorage
            api:
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true}
            NEON));

        $this->assertSame($container->getService('keys'), self::storage($container), 'no cache storage is asked for');
        $this->assertFalse($container->hasService('api.idempotency.storage'));
    }

    public function testTheStorageKeyAloneGivesThePresenterTheStorage(): void
    {
        // an application that adds its endpoints with ApiDecider::addApi() in its own code has no endpoint in neon
        $container = ContainerFactory::create("api:\n    idempotency: {storage: memory}");

        $this->assertInstanceOf(InMemoryIdempotencyStorage::class, self::storage($container));
    }

    public function testTheStorageIsCreatedOnceForAllRequests(): void
    {
        $container = ContainerFactory::create("api:\n    idempotency: {storage: memory}");

        $this->assertFalse($container->isCreated('api.idempotency.storage'), 'not with the container');
        $this->assertSame(self::storage($container), self::storage($container));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function authorizations(): iterable
    {
        $plain = PlainAuthorization::class;
        $identity = IdentityAuthorization::class;
        $error = 'Endpoint POST /v1/payments (api.endpoints[0]) is idempotent, but its authorization Tomaj\NetteApi\Test\DI\Fixtures\PlainAuthorization does not implement Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface, so the kept response of one caller could not be told from the response of another. Implement getIdentity() in the authorization (BearerTokenAuthorization returns the token), or remove the idempotency of the endpoint.';
        yield 'a class without an identity' => ['', '', ", authorization: $plain", $error];
        yield 'a statement without an identity' => ['', '', ", authorization: $plain()", $error];
        yield 'a name without an identity' => ['', "authorizations: {plain: $plain}", ', authorization: plain', $error];
        yield 'a service without an identity' => ["services:\n    plain: $plain\n", '', ', authorization: @plain', $error];
        yield 'the default without an identity' => ['', "defaults: {authorization: $plain}", '', $error];
        yield 'a class with an identity' => ['', '', ", authorization: $identity", null];
        yield 'a name with an identity' => ['', "authorizations: {users: $identity}", ', authorization: users', null];
        yield 'a service with an identity' => ["services:\n    users: $identity\n", '', ', authorization: @users', null];
        yield 'a service known only by an interface' => ["services:\n    users: {type: Tomaj\\NetteApi\\Authorization\\ApiAuthorizationInterface, factory: $identity}\n", '', ', authorization: @users', null];
        yield 'no authorization' => ['', '', '', null];
        yield 'the default turned off' => ['', "defaults: {authorization: $plain}", ', authorization: false', null];
        yield 'the default replaced' => ['', "defaults: {authorization: $plain}", ", authorization: $identity", null];
    }

    /**
     * A kept response belongs to the caller that made the request: an authorization that cannot name the caller
     * would let every caller of the endpoint read it, so the container does not compile.
     */
    #[DataProvider('authorizations')]
    public function testAnIdempotentEndpointNeedsAnAuthorizationWithAnIdentity(string $services, string $option, string $endpoint, ?string $error): void
    {
        $neon = self::neon($services . "api:\n    idempotency: {storage: memory}\n    $option\n    endpoints:\n        - {method: POST, version: 1, package: payments, handler: {handler}, idempotency: true$endpoint}\n");
        if ($error !== null) {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionMessage($error);
        }

        $this->assertSame(['POST v1/payments/' => [86400, false, 300]], self::policies(ContainerFactory::create($neon)));
    }

    public function testAnEndpointThatIsNotIdempotentKeepsAnAuthorizationWithoutAnIdentity(): void
    {
        $container = ContainerFactory::create(self::neon(<<<NEON
            api:
                idempotency: {storage: memory}
                endpoints:
                    - {method: POST, version: 1, package: payments, handler: {handler}, authorization: Tomaj\NetteApi\Test\DI\Fixtures\PlainAuthorization}
            NEON));

        $this->assertSame(['POST v1/payments/' => null], self::policies($container));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function misconfigurations(): iterable
    {
        $endpoint = "    endpoints:\n        - {method: %s, version: 1, package: payments, handler: Tomaj\\NetteApi\\Handlers\\EchoHandler, idempotency: %s}";
        $post = sprintf($endpoint, 'POST', 'true');
        $interval = "Use a number of seconds (60) or a number with a unit: '30 seconds', '1 minute', '2 hours', '1 day' (units s, sec, second(s), m, min, minute(s), h, hour(s), d, day(s)).";
        $fake = FakeRedisClient::class;
        $memory = InMemoryIdempotencyStorage::class;
        $clients = 'Use @service with a Redis client, or a class: Redis, RedisCluster, Predis\ClientInterface, Tomaj\NetteApi\RateLimit\Redis\RedisClientInterface.';

        yield 'ttl is not an interval' => ["api:\n    idempotency: {ttl: soon}", "api.idempotency.ttl: 'soon' is not an interval. $interval"];
        yield 'ttl of no seconds' => ["api:\n    idempotency: {ttl: 0}", "api.idempotency.ttl: '0' is shorter than 1 second. Use at least 1 second, for example '1 minute'."];
        yield 'lockTtl is not an interval' => ["api:\n    idempotency: {lockTtl: soon}", "api.idempotency.lockTtl: 'soon' is not an interval. $interval"];
        yield 'ttl of an endpoint' => ["api:\n    idempotency: {storage: memory}\n" . sprintf($endpoint, 'POST', '{ttl: soon}'), "The idempotency ttl of endpoint POST /v1/payments (api.endpoints[0]): 'soon' is not an interval. $interval"];
        yield 'no methods' => ["api:\n    idempotency: {methods: []}", 'api.idempotency.methods is an empty list, so no endpoint could be idempotent. List the methods, for example methods: [POST, PATCH], or remove the option.'];
        yield 'a misspelled method' => ["api:\n    idempotency: {methods: [POST, PACH]}", "api.idempotency.methods[1] 'PACH' is not a method an Idempotency-Key is used with. Did you mean 'PATCH'? Use 'POST', 'PATCH', 'PUT', 'DELETE', for example methods: [POST, PATCH]."];
        yield 'a safe method' => ["api:\n    idempotency: {methods: [get]}", "api.idempotency.methods[0] 'get' is not a method an Idempotency-Key is used with. A GET request is safe to repeat without one. Use 'POST', 'PATCH', 'PUT', 'DELETE', for example methods: [POST, PATCH]."];
        yield 'HEAD' => ["api:\n    idempotency: {methods: [HEAD]}", "api.idempotency.methods[0] 'HEAD' is not a method an Idempotency-Key is used with. A HEAD request is safe to repeat without one."];
        yield 'OPTIONS' => ["api:\n    idempotency: {methods: [PUT, OPTIONS]}", "api.idempotency.methods[1] 'OPTIONS' is not a method an Idempotency-Key is used with. A OPTIONS request is safe to repeat without one."];
        yield 'an unknown method' => ["api:\n    idempotency: {methods: [PURGE]}", "api.idempotency.methods[0] 'PURGE' is not a method an Idempotency-Key is used with. Use 'POST', 'PATCH', 'PUT', 'DELETE', for example methods: [POST, PATCH]."];
        yield 'an idempotent GET' => ["api:\n    idempotency: {storage: memory}\n" . sprintf($endpoint, 'GET', 'true'), 'Endpoint GET /v1/payments (api.endpoints[0]) is idempotent, but an Idempotency-Key is used only with POST, PATCH, PUT, DELETE: a GET request is safe to repeat without one. Remove the idempotency of the endpoint. #[Idempotent] applies to every route of its class, so keep the routes of other methods in another handler class.'];
        yield 'an idempotent GET with options' => ["api:\n    idempotency: {storage: memory}\n" . sprintf($endpoint, 'GET', '{required: true}'), 'Endpoint GET /v1/payments (api.endpoints[0]) is idempotent, but an Idempotency-Key is used only with POST, PATCH, PUT, DELETE: a GET request is safe to repeat without one.'];
        yield 'a method out of the list' => ["api:\n    idempotency: {storage: memory}\n" . sprintf($endpoint, 'PUT', 'true'), 'Endpoint PUT /v1/payments (api.endpoints[0]) is idempotent, but its method is not in api.idempotency.methods (POST, PATCH). Add the method there, for example idempotency: {methods: [POST, PATCH, PUT]}, or remove the idempotency of the endpoint.'];
        yield 'a method out of an own list' => ["api:\n    idempotency: {storage: memory, methods: [delete]}\n" . $post, 'Endpoint POST /v1/payments (api.endpoints[0]) is idempotent, but its method is not in api.idempotency.methods (DELETE). Add the method there, for example idempotency: {methods: [DELETE, POST]}, or remove the idempotency of the endpoint.'];
        yield 'an unknown storage' => ["api:\n    idempotency: {storage: redi}\n" . $post, "api.idempotency.storage 'redi' is not known. Did you mean 'redis'? Use cache (Nette cache, the default, atomic only on one server), memory (one PHP process only, for tests), redis (atomic, needs idempotency.redis), @service or a class implementing Tomaj\\NetteApi\\Idempotency\\IdempotencyStorageInterface."];
        yield 'an unknown storage without an endpoint' => ["api:\n    idempotency: {storage: files}", "api.idempotency.storage 'files' is not known. Use cache (Nette cache, the default, atomic only on one server), memory"];
        yield 'a storage of another type' => ["api:\n    idempotency: {storage: stdClass}", "Class 'stdClass' in api.idempotency.storage must implement Tomaj\\NetteApi\\Idempotency\\IdempotencyStorageInterface, but it does not. Implement the interface in the class, or use another class."];
        yield 'redis without a client' => ["api:\n    idempotency: {storage: redis}", "api.idempotency.storage is redis, but api.idempotency.redis is not set. Add the Redis client service, for example idempotency: {storage: redis, redis: @redis} with services: {redis: Redis()} (ext-redis, call connect() in the setup) or Predis\\Client('tcp://127.0.0.1:6379') (predis/predis)."];
        yield 'a client that is not Redis' => ["api:\n    idempotency: {storage: redis, redis: stdClass}", "api.idempotency.redis stdClass is stdClass, which is not a Redis client. $clients"];
        yield 'a client service without @' => ["services:\n    redis: $fake\napi:\n    idempotency: {storage: redis, redis: redis}", "api.idempotency.redis 'redis' is neither a @service nor a class, for a service write @redis. $clients"];
        yield 'a client without the redis storage' => ["api:\n    idempotency: {redis: $fake}\n" . $post, 'api.idempotency.redis is set, but it is used only with storage: redis and the storage is cache, so the keys would not be in Redis. Add storage: redis, or remove it.'];
        yield 'a client with another storage' => ["api:\n    idempotency: {storage: memory, redis: $fake}", 'api.idempotency.redis is set, but it is used only with storage: redis and the storage is memory, so the keys would not be in Redis. Add storage: redis, or remove it.'];
        yield 'a prefix without the redis storage' => ["api:\n    idempotency: {prefix: 'app:'}", 'api.idempotency.prefix is set, but it is used only with storage: redis and the storage is cache, so the keys would not be in Redis. Add storage: redis, or remove it.'];
        yield 'a prefix with an own storage' => ["api:\n    idempotency: {storage: $memory(), prefix: 'app:'}", "api.idempotency.prefix is set, but it is used only with storage: redis and the storage is $memory(...), so the keys would not be in Redis."];
        yield 'the cache without a cache storage' => ["parameters:\n    tempDir: /app/temp\napi:\n" . $post, 'The idempotent endpoints use api.idempotency.storage cache (the default), but no Nette\Caching\Storage service exists. Register the cache extension (extensions: {cache: Nette\Bridges\CacheDI\CacheExtension(%tempDir%)}, nette/bootstrap does it for you), or choose another storage, for example idempotency: {storage: redis, redis: @redis}.'];
        yield 'the cache named, without a cache storage' => ["parameters:\n    tempDir: /app/temp\napi:\n    idempotency: {storage: cache}", 'The idempotent endpoints use api.idempotency.storage cache (the default), but no Nette\Caching\Storage service exists.'];
        yield 'the cache without the tempDir' => ["services:\n    - Nette\\Caching\\Storages\\MemoryStorage\napi:\n" . $post, 'api.idempotency.storage cache (the default) keeps its lock files in %tempDir%, but the tempDir parameter is not set. Set it (nette/bootstrap does it for you), or choose another storage, for example idempotency: {storage: redis, redis: @redis}.'];
        yield 'two storage services' => ["services:\n    one: $memory\n    two: $memory\napi:\n" . $post, "Services 'one', 'two' implement Tomaj\\NetteApi\\Idempotency\\IdempotencyStorageInterface and api.idempotency.storage is not set, so the api extension does not know which one keeps the idempotency keys. Choose one, for example idempotency: {storage: @one}."];

        yield 'a misspelled key' => ["api:\n    idempotency: {storag: memory}", "Unexpected item 'api › idempotency › storag', did you mean 'storage'? Allowed keys in api.idempotency: storage, redis, prefix, ttl, lockTtl, required, methods."];
        yield 'not a map' => ["api:\n    idempotency: 5", "The item 'api › idempotency' expects to be array, 5 given. idempotency is a map, for example idempotency: {storage: redis, redis: @redis, ttl: 24 hours}."];
        yield 'storage of another type' => ["api:\n    idempotency: {storage: 5}", "The item 'api › idempotency › storage' expects to be string|Nette\\DI\\Definitions\\Statement|null, 5 given. Use 'cache' (the default), 'memory', 'redis', a class implementing Tomaj\\NetteApi\\Idempotency\\IdempotencyStorageInterface, @serviceName, or a statement like App\\MyClass(arguments)."];
        yield 'redis of another type' => ["api:\n    idempotency: {storage: redis, redis: 5}", "The item 'api › idempotency › redis' expects to be string|Nette\\DI\\Definitions\\Statement|null, 5 given. Use a Redis client (\\Redis, \\RedisCluster, Predis\\ClientInterface or Tomaj\\NetteApi\\RateLimit\\Redis\\RedisClientInterface), @serviceName, or a statement like App\\MyClass(arguments)."];
        yield 'prefix of another type' => ["api:\n    idempotency: {prefix: 5}", "The item 'api › idempotency › prefix' expects to be string, 5 given. Use a string, for example prefix: myapp:idempotency:."];
        yield 'ttl of another type' => ["api:\n    idempotency: {ttl: [1]}", "The item 'api › idempotency › ttl' expects to be int|string, array given. Use seconds or a text like '30 minutes', '24 hours', '7 days', for example ttl: 24 hours."];
        yield 'lockTtl of another type' => ["api:\n    idempotency: {lockTtl: true}", "The item 'api › idempotency › lockTtl' expects to be int|string, true given. Use seconds or a text like '30 seconds', '5 minutes', for example lockTtl: 5 minutes."];
        yield 'required of another type' => ["api:\n    idempotency: {required: maybe}", "The item 'api › idempotency › required' expects to be bool, 'maybe' given. Use true or false."];
        yield 'methods not a list' => ["api:\n    idempotency: {methods: POST}", "The item 'api › idempotency › methods' expects to be null or list, 'POST' given. Use a list of methods, for example methods: [POST, PATCH]."];
        yield 'a method of another type' => ["api:\n    idempotency: {methods: [1]}", "The item 'api › idempotency › methods › 0' expects to be string, 1 given. A method is a string, for example methods: [POST, PATCH]."];
        yield 'the default with options' => ["api:\n    defaults: {idempotency: {ttl: 1 hour}}", "The item 'api › defaults › idempotency' expects to be bool, array given. Use true or false; the ttl and required of all endpoints are in api.idempotency."];
        yield 'an endpoint with a text' => ["api:\n" . sprintf($endpoint, 'POST', 'always'), "The item 'api › endpoints › 0 › idempotency' expects to be bool|array|null, 'always' given. Use true, false, or a map, for example idempotency: {ttl: 1 hour, required: true}."];
        yield 'an endpoint with a misspelled key' => ["api:\n" . sprintf($endpoint, 'POST', '{tll: 1 hour}'), "Unexpected item 'api › endpoints › 0 › idempotency › tll', did you mean 'ttl'? Allowed keys in api.endpoints[0].idempotency: ttl, required."];
        yield 'an endpoint ttl of another type' => ["api:\n" . sprintf($endpoint, 'POST', '{ttl: [1]}'), "The item 'api › endpoints › 0 › idempotency › ttl' expects to be int|string|null, array given. Use seconds or a text like '30 minutes', '24 hours', '7 days', for example ttl: 1 hour."];
        yield 'an endpoint required of another type' => ["api:\n" . sprintf($endpoint, 'POST', '{required: 5}'), "The item 'api › endpoints › 0 › idempotency › required' expects to be null or bool, 5 given. Use true or false."];
    }

    #[DataProvider('misconfigurations')]
    public function testAMisconfigurationFailsTheCompilationWithTheWayToFixIt(string $neon, string $message): void
    {
        try {
            ContainerFactory::compile($neon);
            $this->fail('The configuration should fail.');
        } catch (InvalidConfigurationException $e) {
            // nette/schema joins the path with non-breaking spaces: 'api › idempotency'
            $this->assertStringStartsWith($message, str_replace("\u{a0}", ' ', $e->getMessage()));
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function misplacedAttributes(): iterable
    {
        $namespace = 'Tomaj\NetteApi\Test\DI\Discovery';
        yield 'on a method' => ['IdempotentOnMethod', "Attribute #[Idempotent] on method $namespace\\IdempotentOnMethod\\MethodHandler::handle() is ignored, endpoint attributes work only on the handler class. Move it above \"class MethodHandler\"."];
        yield 'without a route' => ['IdempotentNoRoute', "Class $namespace\\IdempotentNoRoute\\KeyOnlyHandler has #[Idempotent] but no route attribute, so it defines no endpoint and #[Idempotent] is ignored. Add a route attribute, for example #[Get(1, 'users')], or remove #[Idempotent]."];
        yield 'on a class with a GET route' => ['IdempotentGet', "Endpoint GET /v1/reports (#[Get] on $namespace\\IdempotentGet\\ReportsHandler) is idempotent, but an Idempotency-Key is used only with POST, PATCH, PUT, DELETE: a GET request is safe to repeat without one. Remove the idempotency of the endpoint. #[Idempotent] applies to every route of its class, so keep the routes of other methods in another handler class."];
        yield 'turned off with options' => ['IdempotentOffWithOptions', "Invalid endpoint attribute on $namespace\\IdempotentOffWithOptions\\OffHandler (#[Idempotent(false)] turns the idempotency off, so its ttl and required would be ignored. Use either #[Idempotent(false)] or #[Idempotent(ttl: '1 hour', required: true)].). Check the attribute arguments"];
    }

    #[DataProvider('misplacedAttributes')]
    public function testAMisplacedAttributeFailsTheCompilation(string $directory, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        ContainerFactory::compile("api:\n    idempotency: {storage: memory}\n    discovery: {paths: [" . __DIR__ . "/Discovery/$directory]}");
    }

    public function testARepeatedRequestGetsTheFirstResponseThroughTheContainer(): void
    {
        CountingHandler::$runs = 0;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/v1/payments/create';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'payment-1';
        $container = ContainerFactory::create(<<<NEON
            api:
                idempotency: {storage: memory}
                defaults: {idempotency: true}
                endpoints:
                    - {method: POST, version: 1, package: payments, action: create, handler: Tomaj\NetteApi\Test\DI\Fixtures\CountingHandler}
            NEON);
        $request = new Request('Api:Api:default', 'POST', ['version' => '1', 'package' => 'payments', 'apiAction' => 'create']);

        $first = self::presenter($container)->run($request);
        $second = self::presenter($container)->run($request);

        $this->assertSame(1, CountingHandler::$runs, 'the handler ran for the first request only');
        $this->assertSame([201, '{"run":1}'], self::sent($first, $container));
        $this->assertSame([201, '{"run":1}'], self::sent($second, $container));
    }

    /**
     * Issues #201 and #208: role and ACL rules wrap the authorization of the endpoint, and a key still belongs to the caller
     * that the wrapped authorization names
     */
    public function testAnEndpointWithAccessRulesKeepsAKeyPerCaller(): void
    {
        CountingHandler::$runs = 0;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/v1/payments/create';
        $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'payment-1';
        $container = ContainerFactory::create(<<<NEON
            services:
                - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
            api:
                idempotency: {storage: memory}
                security: {identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities}
                endpoints:
                    - {method: POST, version: 1, package: payments, action: create, handler: Tomaj\NetteApi\Test\DI\Fixtures\CountingHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization, authorize: {role: editor}, idempotency: true}
            NEON);
        $request = new Request('Api:Api:default', 'POST', ['version' => '1', 'package' => 'payments', 'apiAction' => 'create']);
        $sentTo = static function (string $token) use ($container, $request): array {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
            return self::sent(self::presenter($container)->run($request), $container);
        };

        $this->assertSame([201, '{"run":1}'], $sentTo('token-of-emil-the-editor'));
        $this->assertSame([201, '{"run":2}'], $sentTo('token-of-olga-the-owner'), 'another editor with the same key gets a response of its own');
        $this->assertSame([201, '{"run":1}'], $sentTo('token-of-emil-the-editor'));
        $this->assertSame([201, '{"run":2}'], $sentTo('token-of-olga-the-owner'));
        $this->assertSame(2, CountingHandler::$runs);
    }

    /**
     * @return array{int, string} the status and the body the client gets
     */
    private static function sent(IResponse $response, Container $container): array
    {
        self::assertInstanceOf(PsrApiResponse::class, $response);
        ob_start();
        $response->send($container->getByType(IRequest::class), new HttpResponse());
        return [$response->getCode(), (string) ob_get_clean()];
    }
}
