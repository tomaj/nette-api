<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\Attributes\DataProvider;
use Nette\Application\LinkGenerator;
use Nette\Application\Routers\RouteList;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Nette\DI\Container;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\OpenApiHandler;
use Tomaj\NetteApi\Link\ApiLink;
use Tomaj\NetteApi\OpenApi\SpecBuilder;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\TextApiResponse;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\PingHandler;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\UserListHandler;

/**
 * Generated spec must stay byte-identical. Regenerate snapshots with UPDATE_SNAPSHOTS=1 only for intentional changes.
 */
final class OpenApiSnapshotTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string, string, array<string, mixed>, array<(int | string), mixed>}>
     */
    public static function provideSpecs(): \Iterator
    {
        yield 'v1 json' => ['1', 'json', [], []];
        yield 'v1 yaml' => ['1', 'yaml', [], []];
        yield 'v2 json' => ['2', 'json', [], []];
        yield 'v1 init data and allowed endpoints' => [
            '1',
            'json',
            ['info' => ['title' => 'My API', 'description' => 'Custom'], 'servers' => [['url' => 'https://api.example.com']]],
            ['users' => ['get', 'PUT'], 'import/*' => 'post', 'ping'],
        ];
    }

    /**
     * @param array<string, mixed> $initData
     * @param array<string|int, mixed> $allowedEndpoints
     */
    #[DataProvider('provideSpecs')]
    public function testSpecIsUnchanged(string $version, string $format, array $initData, array $allowedEndpoints): void
    {
        $apiDecider = ApiFixtures::apiDecider();
        $apiDecider->addApi(
            new EndpointIdentifier('GET', $version, 'docs', 'open-api'),
            new OpenApiHandler($apiDecider, ApiFixtures::apiLink(), ApiFixtures::request(), $initData, $allowedEndpoints),
            new NoAuthorization()
        );

        $response = $apiDecider->getApi('GET', $version, 'docs', 'open-api')->getHandler()->handle(['format' => $format]);
        $this->assertSame(200, $response->getCode());

        if ($format === 'yaml') {
            $this->assertInstanceOf(TextApiResponse::class, $response);
            ob_start();
            $response->send(ApiFixtures::request(), new Response());
            $output = (string) ob_get_clean();
        } else {
            $this->assertInstanceOf(JsonApiResponse::class, $response);
            $output = json_encode($response->getPayload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        }

        $this->assertMatchesSnapshot(preg_replace('/[^a-z0-9]+/', '-', $this->dataName()) . '.' . $format, $output);
    }

    public function testDeprecatedEndpoints(): void
    {
        $apiDecider = new ApiDecider(new Container());
        $deprecation = new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');
        $apiDecider->addApi(new EndpointIdentifier('GET', '1', 'users'), new UserListHandler(), new NoAuthorization(), null, [], $deprecation);
        $apiDecider->addApi(new EndpointIdentifier('GET', '1', 'ping'), new PingHandler(), new NoAuthorization(), null, [], new Deprecation('2026-11-01T12:00:00+02:00'));
        $apiDecider->addApi(new EndpointIdentifier('GET', '2', 'users'), new UserListHandler(), new NoAuthorization());
        $apiDecider->addApi(new EndpointIdentifier('GET', '1', 'docs', 'open-api'), new OpenApiHandler($apiDecider, ApiFixtures::apiLink(), ApiFixtures::request()), new NoAuthorization());

        $response = $apiDecider->getApi('GET', '1', 'docs', 'open-api')->getHandler()->handle(['format' => 'json']);

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $output = json_encode($response->getPayload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        $this->assertMatchesSnapshot('deprecated-endpoints.json', $output);
    }

    public function testSpecWithoutEndpoint(): void
    {
        $handler = new OpenApiHandler(ApiFixtures::apiDecider(), ApiFixtures::apiLink(), ApiFixtures::request());
        $response = $handler->handle(['format' => 'json']);
        $output = json_encode($response->getPayload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $this->assertMatchesSnapshot('no-endpoint.json', $output);
    }

    public function testCustomSpecBuilder(): void
    {
        $specBuilder = new class extends SpecBuilder {
            public function build(array $apis, ?string $version, string $baseUrl, ApiLink $apiLink, array $initData = [], array $allowedEndpoints = []): array
            {
                $spec = parent::build($apis, $version, $baseUrl, $apiLink, $initData, $allowedEndpoints);
                $spec['info']['x-generated-by'] = 'custom';
                return $spec;
            }
        };

        $handler = new OpenApiHandler(ApiFixtures::apiDecider(), ApiFixtures::apiLink(), ApiFixtures::request(), [], [], $specBuilder);
        $response = $handler->handle(['format' => 'json']);

        $this->assertInstanceOf(JsonApiResponse::class, $response);
        $this->assertSame('custom', $response->getPayload()['info']['x-generated-by']);
    }

    public function testApiLinkOfHandlerIsUsedWithInjectedSpecBuilder(): void
    {
        $router = new RouteList();
        $router->addRoute('admin-api/v<version>/<package>[/<apiAction>]', 'Api:Api:default');
        $adminApiLink = new ApiLink(new LinkGenerator($router, new UrlScript(ApiFixtures::BASE_URL)));

        $apiDecider = ApiFixtures::apiDecider();
        $apiDecider->addApi(
            new EndpointIdentifier('GET', '2', 'docs', 'open-api'),
            new OpenApiHandler($apiDecider, $adminApiLink, ApiFixtures::request(), [], [], new SpecBuilder()),
            new NoAuthorization()
        );

        $response = $apiDecider->getApi('GET', '2', 'docs', 'open-api')->getHandler()->handle(['format' => 'json']);

        $this->assertSame(['/admin-api/v2/ping', '/admin-api/v2/users', '/admin-api/v2/docs/open-api'], array_keys($response->getPayload()['paths']));
    }

    private function assertMatchesSnapshot(string $name, string $actual): void
    {
        $file = __DIR__ . '/snapshots/' . $name;
        if (getenv('UPDATE_SNAPSHOTS')) {
            file_put_contents($file, $actual);
            self::markTestIncomplete('Snapshot ' . $name . ' was written, run tests again');
        }

        $this->assertFileExists($file, 'Snapshot ' . $name . ' is missing, create it with UPDATE_SNAPSHOTS=1');
        $this->assertSame(file_get_contents($file), $actual);
    }
}
