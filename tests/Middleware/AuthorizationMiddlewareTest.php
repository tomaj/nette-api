<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Middleware\AuthorizationMiddleware;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;
use Tomaj\NetteApi\Test\Security\GivenCaller;
use Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler;
use Tomaj\NetteApi\Test\Security\Handlers\BanReaderHandler;
use Tomaj\NetteApi\Test\Security\NewsroomPermission;
use Tomaj\NetteApi\Test\Security\ShiftAuthorization;

/**
 * Issue 208: not signed in answers 401, signed in and not allowed answers 403, both through the error handler.
 */
final class AuthorizationMiddlewareTest extends TestCase
{
    use LogDirectory;

    /** @var RequestHandlerInterface&object{seen: ServerRequestInterface|null} */
    private object $next;

    private function process(ApiAuthorizationInterface $authorization, ?ApiHandlerInterface $handler = null): ResponseInterface
    {
        $api = new Api(new EndpointIdentifier('GET', 1, 'articles', 'edit'), $handler ?? new EchoHandler(), $authorization);
        $this->next = Support::handler();
        return new AuthorizationMiddleware(new DefaultErrorHandler(new StaticConfigurator(true)))
            ->process(Support::request()->withAttribute(RequestAttributes::API, $api), $this->next);
    }

    /**
     * @return array<string, mixed>
     */
    private static function body(ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        return $body;
    }

    public function testAKnownCallerThatARuleRefusesGets403(): void
    {
        $emil = new GivenCaller(true, new SimpleIdentity(2, ['editor']));
        $response = $this->process(new AclAuthorization($emil, [new Authorize(resource: 'article', privilege: 'publish')], new NewsroomPermission()));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['status' => 'error', 'message' => 'Access denied'], self::body($response));
        $this->assertNull($this->next->seen, 'the handler is not reached');
    }

    public function testACallerNobodyKnowsGets401(): void
    {
        $response = $this->process(new AclAuthorization(new GivenCaller(false, null, 'Token is not valid'), [new Authorize(role: 'admin')]));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(['status' => 'error', 'message' => 'Token is not valid'], self::body($response));
        $this->assertNull($this->next->seen);
    }

    public function testAValidCallerWithoutAnIdentityGets401(): void
    {
        $response = $this->process(new AclAuthorization(new GivenCaller(true, null), [new Authorize(role: 'admin')]));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(['status' => 'error', 'message' => 'Caller identity is not known'], self::body($response));
    }

    public function testACallerThatPassesReachesTheHandlerWithBothIdentities(): void
    {
        $clara = new SimpleIdentity(3, ['editor', 'chief']);
        $response = $this->process(new AclAuthorization(new GivenCaller(true, $clara), [new Authorize(resource: 'article', privilege: 'publish')], new NewsroomPermission()));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(ServerRequestInterface::class, $this->next->seen);
        $this->assertSame('user-3', $this->next->seen->getAttribute(RequestAttributes::IDENTITY));
        $this->assertSame($clara, $this->next->seen->getAttribute(RequestAttributes::SECURITY_IDENTITY));
    }

    public function testAnAuthorizationWithoutIdentitiesLeavesBothAttributesNull(): void
    {
        $response = $this->process(new NoAuthorization());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(ServerRequestInterface::class, $this->next->seen);
        $this->assertSame(
            [RequestAttributes::IDENTITY => null, RequestAttributes::SECURITY_IDENTITY => null],
            array_intersect_key($this->next->seen->getAttributes(), [RequestAttributes::IDENTITY => true, RequestAttributes::SECURITY_IDENTITY => true]),
        );
    }

    public function testAnOwnAuthorizationSaysForbiddenWithoutNetteSecurity(): void
    {
        $offShift = $this->process(new ShiftAuthorization(known: true, onShift: false));
        $this->assertSame(403, $offShift->getStatusCode());
        $this->assertSame(['status' => 'error', 'message' => 'The night shift starts at 22:00'], self::body($offShift));

        $unknown = $this->process(new ShiftAuthorization(known: false, onShift: false));
        $this->assertSame(401, $unknown->getStatusCode());
        $this->assertSame(['status' => 'error', 'message' => 'Badge is not known'], self::body($unknown));

        $this->assertSame(200, $this->process(new ShiftAuthorization(known: true, onShift: true))->getStatusCode());
    }

    /**
     * A handler registered by hand with ApiDecider::addApi() gets no rules from its attributes: it must not be open.
     */
    public function testAHandlerWithRulesThatNobodyChecksIsNotOpen(): void
    {
        $response = $this->process(new NoAuthorization(), new AdminReportHandler());

        $this->assertSame(500, $response->getStatusCode());
        $this->assertNull($this->next->seen, 'the handler is not reached');
        $this->assertSame(
            'Handler ' . AdminReportHandler::class . ' has #[Authorize], but the authorization of its endpoint (' . NoAuthorization::class . ') does not check the rules. '
            . 'The api extension adds them to the endpoints it registers; for an endpoint added by hand with ApiDecider::addApi() wrap the authorization in ' . AclAuthorization::class . '.',
            self::body($response)['detail'],
        );
        $this->assertStringContainsString('does not check the rules', $this->logged('exception'));
    }

    public function testTheRulesOfAParentClassCountToo(): void
    {
        $this->assertSame(500, $this->process(new NoAuthorization(), new BanReaderHandler())->getStatusCode());
    }

    public function testAHandlerWithRulesBehindAnAclAuthorizationIsReached(): void
    {
        $anna = new GivenCaller(true, new SimpleIdentity(1, ['admin']));
        $response = $this->process(new AclAuthorization($anna, [new Authorize(role: 'admin')]), new AdminReportHandler());

        $this->assertSame(200, $response->getStatusCode());
        $this->assertInstanceOf(ServerRequestInterface::class, $this->next->seen);
    }
}
