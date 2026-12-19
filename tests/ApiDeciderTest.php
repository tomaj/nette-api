<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Params;

use Tomaj\NetteApi\EndpointInterface;
use Nette\DI\Container;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\AlwaysOkHandler;
use Tomaj\NetteApi\Handlers\CorsPreflightHandler;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Idempotency\IdempotencyPolicy;
use Tomaj\NetteApi\Params\PathInputParam;

final class ApiDeciderTest extends TestCase
{
    /** @var Container */
    private Container $container;

    protected function setUp(): void
    {
        $this->container = new Container();
    }

    public function testDefaultHandlerWithNoRegisteredHandlers(): void
    {

        $apiDecider = new ApiDecider($this->container);
        $result = $apiDecider->getApi('POST', '1', 'article', 'list');

        $this->assertInstanceOf(EndpointIdentifier::class, $result->getEndpoint());
        $this->assertInstanceOf(NoAuthorization::class, $result->getAuthorization());
        $this->assertInstanceOf(DefaultHandler::class, $result->getHandler());
    }

    public function testLookingUpAPlainHandlerDoesNotReadItsParams(): void
    {
        $handler = new class extends AlwaysOkHandler {
            public int $calls = 0;

            public function params(): array
            {
                $this->calls++;
                return parent::params();
            }
        };
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'users', 'list'), $handler, new NoAuthorization());

        $this->assertSame($handler, $apiDecider->getApi('GET', '1', 'users', 'list')->getHandler());
        $this->assertSame(0, $handler->calls, 'the presenter reads params() once, a lookup must not read it again');
    }

    public function testAMalformedTemplateIsRefusedWhenItIsAdded(): void
    {
        $apiDecider = new ApiDecider($this->container);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("GET v1/users/{id: '{id' is not a path parameter in the endpoint URL 'v1/users/{id'.");
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'users', '{id'), AlwaysOkHandler::class, new NoAuthorization());
    }

    public function testAnEndpointWithATemplateIsFoundByItsLiteralUrl(): void
    {
        $handler = new class extends AlwaysOkHandler {
            public function params(): array
            {
                return [new PathInputParam('id')];
            }
        };
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'users', '{id}/detail'), $handler, new NoAuthorization());

        // the API console opens the endpoint like this
        $this->assertSame($handler, $apiDecider->getApi('GET', '1', 'users', '{id}/detail')->getHandler());
    }

    public function testTheDeprecationOfAnEndpointReachesEveryWayItIsFound(): void
    {
        $deprecation = new Deprecation('2026-11-01', '2027-06-30');
        $handler = new class extends AlwaysOkHandler {
            public function params(): array
            {
                return [new PathInputParam('id')];
            }
        };
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'users', 'list'), new AlwaysOkHandler(), new NoAuthorization(), null, [], $deprecation);
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'orders', '{id}/detail'), $handler, new NoAuthorization(), null, [], $deprecation);
        $apiDecider->addApi(new EndpointIdentifier('GET', 1, 'orders', 'list'), new AlwaysOkHandler(), new NoAuthorization());

        $this->assertSame($deprecation, $apiDecider->getApi('GET', '1', 'users', 'list')->getDeprecation());
        $this->assertSame($deprecation, $apiDecider->matchPath('GET', '1', 'orders', '5', 'detail')?->getDeprecation());
        $this->assertSame([$deprecation, $deprecation, null], array_map(static fn (Api $api): ?Deprecation => $api->getDeprecation(), $apiDecider->getApis()));
        $this->assertNull($apiDecider->getApi('GET', '1', 'orders', 'list')->getDeprecation());
        $this->assertNull($apiDecider->getApi('GET', '1', 'nothing')->getDeprecation());
    }

    /**
     * Issue #201: the policy an endpoint was added with reaches the request, whichever way the endpoint is found
     */
    public function testAnEndpointKeepsItsIdempotencyPolicyHoweverItIsFound(): void
    {
        $handler = new class extends AlwaysOkHandler {
            public function params(): array
            {
                return [new PathInputParam('id')];
            }
        };
        $policy = new IdempotencyPolicy('1 hour', true);
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(new EndpointIdentifier('POST', 1, 'payments', 'create'), new AlwaysOkHandler(), new NoAuthorization(), idempotency: $policy);
        $apiDecider->addApi(new EndpointIdentifier('PATCH', 1, 'payments', '{id}'), $handler, new NoAuthorization(), idempotency: $policy);
        $apiDecider->addApi(new EndpointIdentifier('POST', 1, 'notes', 'create'), new AlwaysOkHandler(), new NoAuthorization());

        $this->assertSame($policy, $apiDecider->getApi('POST', '1', 'payments', 'create')->getIdempotency());
        $this->assertSame($policy, $apiDecider->matchPath('PATCH', '1', 'payments', '15')?->getIdempotency());
        $this->assertSame([$policy, $policy, null], array_map(static fn (Api $api): ?IdempotencyPolicy => $api->getIdempotency(), $apiDecider->getApis()));
        $this->assertNull($apiDecider->getApi('POST', '1', 'notes', 'create')->getIdempotency(), 'an endpoint added without a policy ignores the header');
        $this->assertNull($apiDecider->getApi('POST', '1', 'unknown')->getIdempotency());
    }

    public function testFindRightHandler(): void
    {
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(
            new EndpointIdentifier('POST', '2', 'comments', 'list'),
            new AlwaysOkHandler(),
            new NoAuthorization()
        );

        $result = $apiDecider->getApi('POST', '2', 'comments', 'list');

        $this->assertInstanceOf(EndpointIdentifier::class, $result->getEndpoint());
        $this->assertInstanceOf(NoAuthorization::class, $result->getAuthorization());
        $this->assertInstanceOf(AlwaysOkHandler::class, $result->getHandler());

        $this->assertSame('POST', $result->getEndpoint()->getMethod());
        $this->assertEquals('2', $result->getEndpoint()->getVersion());
        $this->assertSame('comments', $result->getEndpoint()->getPackage());
        $this->assertSame('list', $result->getEndpoint()->getApiAction());
    }

    public function testGetHandlers(): void
    {
        $apiDecider = new ApiDecider($this->container);

        $this->assertCount(0, $apiDecider->getApis());

        $apiDecider->addApi(
            new EndpointIdentifier('POST', '2', 'comments', 'list'),
            new AlwaysOkHandler(),
            new NoAuthorization()
        );

        $this->assertCount(1, $apiDecider->getApis());
    }

    public function testGlobalPreflight(): void
    {
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->enableGlobalPreflight();

        $this->assertCount(0, $apiDecider->getApis());

        $apiDecider->addApi(
            new EndpointIdentifier('POST', '2', 'comments', 'list'),
            new AlwaysOkHandler(),
            new NoAuthorization()
        );

        $this->assertCount(1, $apiDecider->getApis());

        $handler = $apiDecider->getApi('OPTIONS', '2', 'comments', 'list');
        $this->assertInstanceOf(CorsPreflightHandler::class, $handler->getHandler());
    }

    /**
     * Issue 207: the Tracy panel lists the registered endpoints when nothing matched
     */
    public function testGetEndpoints(): void
    {
        $apiDecider = new ApiDecider($this->container);
        $apiDecider->addApi(new EndpointIdentifier('GET', '1', 'users'), new AlwaysOkHandler(), new NoAuthorization());
        $apiDecider->addApi(new EndpointIdentifier('POST', '2', 'comments', 'list'), new AlwaysOkHandler(), new NoAuthorization());

        $urls = array_map(static fn (EndpointInterface $endpoint): string => $endpoint->getMethod() . ' ' . $endpoint->getUrl(), $apiDecider->getEndpoints());

        $this->assertSame(['GET v1/users/', 'POST v2/comments/list'], $urls);
    }
}
