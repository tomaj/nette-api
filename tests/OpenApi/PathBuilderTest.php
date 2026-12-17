<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\OpenApi\EndpointFilter;
use Tomaj\NetteApi\OpenApi\ParameterBuilder;
use Tomaj\NetteApi\OpenApi\PathBuilder;
use Tomaj\NetteApi\OpenApi\SchemaRegistry;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\PostInputParam;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ConfigurableHandler;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\UserListHandler;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Test\Security\NewsroomPermission;

final class PathBuilderTest extends TestCase
{
    public function testBuildPaths(): void
    {
        $apis = [
            new Api(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('POST', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'orders', 'list'), new ConfigurableHandler(), new NoAuthorization()),
        ];

        $paths = new PathBuilder()->build($apis, ApiFixtures::HOST_URL, '', ApiFixtures::apiLink(), new EndpointFilter(), new SchemaRegistry());

        $this->assertSame(['/api/v1/users' => ['get', 'post'], '/api/v1/orders/list' => ['get']], array_map(array_keys(...), $paths));
    }

    public function testFilteredEndpointsAreSkipped(): void
    {
        $apis = [
            new Api(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('POST', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'orders'), new ConfigurableHandler(), new NoAuthorization()),
        ];

        $paths = new PathBuilder()->build($apis, ApiFixtures::HOST_URL, '', ApiFixtures::apiLink(), new EndpointFilter(['users' => 'post']), new SchemaRegistry());

        $this->assertSame(['/api/v1/users' => ['post']], array_map(array_keys(...), $paths));
    }

    public function testOnlyLeadingBasePathIsRemoved(): void
    {
        $apis = [
            new Api(new EndpointIdentifier('GET', '1', 'api-keys'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'users', 'api'), new ConfigurableHandler(), new NoAuthorization()),
        ];

        $paths = new PathBuilder()->build($apis, ApiFixtures::HOST_URL, '/api', ApiFixtures::apiLink(), new EndpointFilter(), new SchemaRegistry());

        $this->assertSame(['/v1/api-keys', '/v1/users', '/v1/users/api'], array_keys($paths));
    }

    public function testBasePath(): void
    {
        $apis = [
            new Api(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler(), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'orders'), new ConfigurableHandler(), new NoAuthorization()),
        ];

        $this->assertSame('', new PathBuilder()->buildBasePath($apis, ApiFixtures::HOST_URL, ApiFixtures::apiLink()));
    }

    public function testOperation(): void
    {
        $authorization = new BearerTokenAuthorization(new StaticTokenRepository(), new StaticIpDetector('127.0.0.1'));
        $api = new Api(new EndpointIdentifier('GET', '1', 'users'), new UserListHandler(), $authorization);

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertSame(['summary', 'description', 'tags', 'deprecated', 'parameters', 'security', 'responses'], array_keys($operation));
        $this->assertSame('List users', $operation['summary']);
        $this->assertSame('Returns paginated list of users', $operation['description']);
        $this->assertSame(['users', 'listing'], $operation['tags']);
        $this->assertTrue($operation['deprecated']);
        $this->assertSame([['Bearer' => []]], $operation['security']);
        $this->assertSame([400, 401, 500, 200, 206, 302], array_keys($operation['responses']));
    }

    public function testADeprecationMarksTheOperationWithTheSunsetDateAndANote(): void
    {
        $deprecation = new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');
        $api = new Api(new EndpointIdentifier('GET', '1', 'ping'), new ConfigurableHandler(), new NoAuthorization(), null, [], $deprecation);

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertSame(['summary', 'description', 'tags', 'deprecated', 'x-sunset', 'responses'], array_keys($operation));
        $this->assertTrue($operation['deprecated']);
        $this->assertSame('2027-06-30', $operation['x-sunset']);
        $this->assertSame('Deprecated since 2026-11-01. Stops working on 2027-06-30. Use GET /v2/users instead. Migration guide: https://api.example.com/docs/migrate-v2', $operation['description'], 'a handler without a description has only the note');
    }

    public function testTheNoteFollowsTheDescriptionOfTheHandlerAndASunsetWithATimeIsInUtc(): void
    {
        $deprecation = new Deprecation('2026-11-01', '2027-06-30T12:30:00+02:00');
        $api = new Api(new EndpointIdentifier('GET', '1', 'users'), new UserListHandler(), new NoAuthorization(), null, [], $deprecation);

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertSame('2027-06-30T10:30:00Z', $operation['x-sunset']);
        $this->assertSame("Returns paginated list of users\n\nDeprecated since 2026-11-01. Stops working on 2027-06-30 10:30:00 UTC.", $operation['description']);
    }

    public function testADeprecationWithoutASunsetDateHasNoSunsetExtension(): void
    {
        $api = new Api(new EndpointIdentifier('GET', '1', 'ping'), new ConfigurableHandler(), new NoAuthorization(), null, [], new Deprecation('2026-11-01'));

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertTrue($operation['deprecated']);
        $this->assertArrayNotHasKey('x-sunset', $operation);
        $this->assertSame('Deprecated since 2026-11-01.', $operation['description']);
    }

    public function testAHandlerThatIsOnlyDeprecatedKeepsItsOperation(): void
    {
        $api = new Api(new EndpointIdentifier('GET', '1', 'users'), new UserListHandler(), new NoAuthorization());

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertTrue($operation['deprecated']);
        $this->assertSame('Returns paginated list of users', $operation['description']);
        $this->assertArrayNotHasKey('x-sunset', $operation);
    }

    /**
     * Issue 208: the rules of an endpoint are in its operation as x-acl, with 401 and 403 and the scheme of the wrapped authorization
     */
    public function testOperationWithRulesListsThemAsAnExtension(): void
    {
        $bearer = new BearerTokenAuthorization(new StaticTokenRepository(), new StaticIpDetector('127.0.0.1'));
        $acl = new AclAuthorization($bearer, [new Authorize(role: 'editor'), new Authorize(resource: 'article', privilege: 'publish')], new NewsroomPermission());
        $api = new Api(new EndpointIdentifier('POST', '1', 'articles', 'publish'), new ConfigurableHandler(), $acl);

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertSame(['summary', 'description', 'tags', 'security', 'x-acl', 'responses'], array_keys($operation));
        $this->assertSame([['role' => 'editor'], ['resource' => 'article', 'privilege' => 'publish']], $operation['x-acl']);
        $this->assertSame([['Bearer' => []]], $operation['security']);
        $this->assertSame([401, 403, 500], array_keys($operation['responses']));
    }

    public function testOperationWithoutInputHasNoBadRequestResponse(): void
    {
        $api = new Api(new EndpointIdentifier('GET', '1', 'ping'), new ConfigurableHandler(), new NoAuthorization());

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertSame(['summary', 'description', 'tags', 'responses'], array_keys($operation));
        $this->assertSame([500], array_keys($operation['responses']));
    }

    public function testOperationWithRequestBody(): void
    {
        $api = new Api(new EndpointIdentifier('POST', '1', 'users'), new ConfigurableHandler([new PostInputParam('name')]), new NoAuthorization());

        $operation = new PathBuilder()->buildOperation($api, new SchemaRegistry());

        $this->assertArrayHasKey('requestBody', $operation);
        $this->assertArrayNotHasKey('parameters', $operation);
        $this->assertSame([400, 500], array_keys($operation['responses']));
    }

    public function testCustomParameterBuilder(): void
    {
        $parameterBuilder = new class extends ParameterBuilder {
            public function build(ApiHandlerInterface $handler): array
            {
                $parameters = parent::build($handler);
                $parameters[] = ['name' => 'X-Request-Id', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string']];
                return $parameters;
            }
        };
        $api = new Api(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler([new GetInputParam('id')]), new NoAuthorization());

        $operation = new PathBuilder($parameterBuilder)->buildOperation($api, new SchemaRegistry());

        $this->assertSame(['id', 'X-Request-Id'], array_column($operation['parameters'], 'name'));

        // bad request depends on handler params, not on parameters added by builder
        $operation = new PathBuilder($parameterBuilder)->buildOperation(new Api(new EndpointIdentifier('GET', '1', 'ping'), new ConfigurableHandler(), new NoAuthorization()), new SchemaRegistry());
        $this->assertSame(['X-Request-Id'], array_column($operation['parameters'], 'name'));
        $this->assertSame([500], array_keys($operation['responses']));
    }
}
