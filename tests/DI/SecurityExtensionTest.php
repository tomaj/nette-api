<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\Application\Request;
use Nette\DI\Container;
use Nette\DI\InvalidConfigurationException;
use Nette\Security\Authorizator;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NetteUserAuthorization;
use Tomaj\NetteApi\DI\EndpointDefinition;
use Tomaj\NetteApi\DI\NetteApiExtension;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ProblemDetailsResponse;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Security\Handlers\MisspelledRuleHandler;
use Tomaj\NetteApi\Test\Security\Handlers\PrivilegeWithoutResourceHandler;
use Tomaj\NetteApi\Test\Security\Handlers\RuleOnMethodHandler;
use Tomaj\NetteApi\Test\Security\NewsroomPermission;

/**
 * Issue 208: endpoints limited by the roles and the ACL of Nette Security, with #[Authorize] on the handler class
 * and the authorize key in neon. Not signed in answers 401, signed in and not allowed answers 403.
 */
final class SecurityExtensionTest extends TestCase
{
    use LogDirectory {
        setUp as private setUpLogDirectory;
        tearDown as private tearDownLogDirectory;
    }

    private const string HANDLERS = 'Tomaj\NetteApi\Test\Security\Handlers';

    private const string NEWSROOM = <<<'NEON'
        services:
            - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
            - Tomaj\NetteApi\Test\Security\NewsroomPermission
        api:
            security:
                identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities
            authorizations:
                bearer: Tomaj\NetteApi\Authorization\BearerTokenAuthorization
            defaults:
                authorization: bearer
            endpoints:
                - {method: GET, version: 1, package: reports, handler: Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler}
                - {method: POST, version: 1, package: articles, action: edit, handler: Tomaj\NetteApi\Test\Security\Handlers\EditArticleHandler}
                - {method: POST, version: 1, package: articles, action: publish, handler: Tomaj\NetteApi\Test\Security\Handlers\PublishArticleHandler}
                - {method: POST, version: 1, package: readers, action: ban, handler: Tomaj\NetteApi\Test\Security\Handlers\BanReaderHandler}
                - {method: GET, version: 1, package: me, handler: Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler}
                - {method: GET, version: 1, package: drafts, handler: Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler, authorize: {resource: article, privilege: edit}}
                - {method: DELETE, version: 1, package: articles, handler: Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler, authorize: [{role: editor}, {resource: article, privilege: publish}]}
                - {method: DELETE, version: 1, package: reports, handler: Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler, authorize: {role: editor}}
        NEON;

    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->setUpLogDirectory();
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $this->tearDownLogDirectory();
    }

    /**
     * @return array{int, array<string, mixed>}
     */
    private static function call(Container $container, string $method, string $package, ?string $action, ?string $token): array
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        if ($token !== null) {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $presenter = $container->getService('api.presenter');
        self::assertInstanceOf(ApiPresenter::class, $presenter);
        $response = $presenter->run(new Request('Api:Api:default', $method, ['version' => '1', 'package' => $package, 'apiAction' => $action]));
        self::assertInstanceOf(JsonApiResponse::class, $response);
        $payload = $response instanceof ProblemDetailsResponse ? $response->getProblem()->toArray() : $response->getPayload();
        self::assertIsArray($payload);
        // the request ID differs on every call; tests/Observability owns it
        unset($payload['requestId']);
        return [$response->getCode(), $payload];
    }

    /**
     * @return \Iterator<string, array{string, string, string|null, string|null, int, array<string, mixed>}>
     */
    public static function calls(): \Iterator
    {
        $denied = ['status' => 'error', 'message' => 'Access denied'];

        // #[Authorize(role: 'admin')]
        yield 'the admin reads the report' => ['GET', 'reports', null, 'token-of-anna-the-admin', 200, ['status' => 'report']];
        yield 'an editor is no admin' => ['GET', 'reports', null, 'token-of-emil-the-editor', 403, $denied];
        yield 'somebody without roles is no admin' => ['GET', 'reports', null, 'token-of-nora-without-roles', 403, $denied];
        yield 'without a token nobody is known' => ['GET', 'reports', null, null, 401, ['status' => 'error', 'message' => 'Authorization header HTTP_Authorization is not set']];
        yield 'a token nobody has' => ['GET', 'reports', null, 'token-that-nobody-has', 401, ['status' => 'error', 'message' => "Token doesn't exists or isn't active"]];
        yield 'a valid token that belongs to nobody' => ['GET', 'reports', null, 'token-of-the-printer', 401, ['status' => 'error', 'message' => 'Caller identity is not known']];

        // #[Authorize(resource: 'article', privilege: 'edit')]
        yield 'the editor edits' => ['POST', 'articles', 'edit', 'token-of-emil-the-editor', 200, ['status' => 'edited']];
        yield 'the admin edits, the ACL allows an admin everything' => ['POST', 'articles', 'edit', 'token-of-anna-the-admin', 200, ['status' => 'edited']];
        yield 'the reader does not edit' => ['POST', 'articles', 'edit', 'token-of-rudo-the-reader', 403, $denied];

        // #[Authorize(role: 'editor')] and #[Authorize(resource: 'article', privilege: 'publish')]
        yield 'the chief editor publishes' => ['POST', 'articles', 'publish', 'token-of-clara-the-chief', 200, ['status' => 'published']];
        yield 'an editor passes only the first rule' => ['POST', 'articles', 'publish', 'token-of-emil-the-editor', 403, $denied];
        yield 'the admin passes only the second rule' => ['POST', 'articles', 'publish', 'token-of-anna-the-admin', 403, $denied];

        // #[Authorize(role: 'admin')] on the parent class, #[Authorize(resource: 'report')] on the handler
        yield 'the admin bans a reader' => ['POST', 'readers', 'ban', 'token-of-anna-the-admin', 200, ['status' => 'banned']];
        yield 'the rule of the parent class refuses the chief' => ['POST', 'readers', 'ban', 'token-of-clara-the-chief', 403, $denied];

        // no rules
        yield 'the handler reads the identity of the token' => ['GET', 'me', null, 'token-of-clara-the-chief', 200, ['id' => 3, 'roles' => ['editor', 'chief']]];
        yield 'without rules a token that belongs to nobody passes' => ['GET', 'me', null, 'token-of-the-printer', 200, ['id' => null, 'roles' => null]];
        yield 'without rules a token is still needed' => ['GET', 'me', null, null, 401, ['status' => 'error', 'message' => 'Authorization header HTTP_Authorization is not set']];

        // authorize: {resource: article, privilege: edit}
        yield 'neon: the editor sees the drafts' => ['GET', 'drafts', null, 'token-of-emil-the-editor', 200, ['id' => 2, 'roles' => ['editor']]];
        yield 'neon: the reader does not' => ['GET', 'drafts', null, 'token-of-rudo-the-reader', 403, $denied];
        yield 'neon: without a token nobody is known' => ['GET', 'drafts', null, null, 401, ['status' => 'error', 'message' => 'Authorization header HTTP_Authorization is not set']];

        // authorize: [{role: editor}, {resource: article, privilege: publish}]
        yield 'neon list: the chief editor deletes' => ['DELETE', 'articles', null, 'token-of-clara-the-chief', 200, ['id' => 3, 'roles' => ['editor', 'chief']]];
        yield 'neon list: an editor passes only the first rule' => ['DELETE', 'articles', null, 'token-of-emil-the-editor', 403, $denied];
        yield 'neon list: the admin passes only the second rule' => ['DELETE', 'articles', null, 'token-of-anna-the-admin', 403, $denied];

        // authorize: {role: editor} in neon and #[Authorize(role: 'admin')] on the handler
        yield 'neon and attribute: the owner has both roles' => ['DELETE', 'reports', null, 'token-of-olga-the-owner', 200, ['status' => 'report']];
        yield 'neon and attribute: the admin lacks the role of the neon rule' => ['DELETE', 'reports', null, 'token-of-anna-the-admin', 403, $denied];
        yield 'neon and attribute: the editor lacks the role of the attribute' => ['DELETE', 'reports', null, 'token-of-emil-the-editor', 403, $denied];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('calls')]
    public function testACallerIsLetInKnownAndRefusedOrNotKnown(string $method, string $package, ?string $action, ?string $token, int $code, array $payload): void
    {
        $container = ContainerFactory::create(self::NEWSROOM);

        $this->assertSame([$code, $payload], self::call($container, $method, $package, $action, $token));
    }

    public function testTheRefusalsGoThroughTheErrorHandler(): void
    {
        $container = ContainerFactory::create(str_replace("api:\n", "api:\n    errors: {format: problemDetails, typeBaseUri: 'https://newsroom.example/problems/'}\n", self::NEWSROOM));

        $this->assertSame(
            [403, ['type' => 'https://newsroom.example/problems/forbidden', 'status' => 403, 'title' => 'Forbidden', 'detail' => 'Access denied']],
            self::call($container, 'GET', 'reports', null, 'token-of-emil-the-editor'),
        );
        $this->assertSame(
            [401, ['type' => 'https://newsroom.example/problems/unauthorized', 'status' => 401, 'title' => 'Unauthorized', 'detail' => 'Authorization header HTTP_Authorization is not set']],
            self::call($container, 'GET', 'reports', null, null),
        );
    }

    /**
     * An AclAuthorization of the application on an endpoint whose handler has #[Authorize]: the extension wraps it
     * in its own, and a caller that the rule of the application refuses gets 403 as with a single AclAuthorization.
     */
    public function testARuleOfAnOwnAclAuthorizationAnswers403BehindTheRulesOfTheHandler(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
            api:
                security:
                    identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities
                authorizations:
                    staff: Tomaj\NetteApi\Authorization\AclAuthorization(Tomaj\NetteApi\Authorization\BearerTokenAuthorization(), [Tomaj\NetteApi\Attribute\Authorize(role: editor)])
                endpoints:
                    - {method: GET, version: 1, package: reports, handler: Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler, authorization: staff}
            NEON);
        $denied = ['status' => 'error', 'message' => 'Access denied'];

        $this->assertSame([403, $denied], self::call($container, 'GET', 'reports', null, 'token-of-anna-the-admin'), 'an admin who is no editor is refused by the rule of the application');
        $this->assertSame([403, $denied], self::call($container, 'GET', 'reports', null, 'token-of-emil-the-editor'), 'an editor who is no admin is refused by the rule of the handler');
        $this->assertSame([200, ['status' => 'report']], self::call($container, 'GET', 'reports', null, 'token-of-olga-the-owner'));
        $this->assertSame([401, ['status' => 'error', 'message' => 'Caller identity is not known']], self::call($container, 'GET', 'reports', null, 'token-of-the-printer'));
    }

    public function testTheRulesWrapTheAuthorizationOfTheEndpoint(): void
    {
        $container = ContainerFactory::create(self::NEWSROOM);
        $rules = [];
        foreach ($container->getByType(ApiDecider::class)->getApis() as $api) {
            $authorization = $api->getAuthorization();
            $key = $api->getEndpoint()->getMethod() . ' ' . $api->getEndpoint()->getUrl();
            if (!$authorization instanceof AclAuthorization) {
                $this->assertInstanceOf(BearerTokenAuthorization::class, $authorization, $key);
                $rules[$key] = null;
                continue;
            }
            $this->assertSame($container->getService('api.authorization.bearer'), $authorization->getAuthorization(), $key);
            $rules[$key] = array_map(static fn (Authorize $rule): array => $rule->toArray(), $authorization->getRules());
        }

        $this->assertSame([
            'GET v1/reports/' => [['role' => 'admin']],
            'POST v1/articles/edit' => [['resource' => 'article', 'privilege' => 'edit']],
            'POST v1/articles/publish' => [['role' => 'editor'], ['resource' => 'article', 'privilege' => 'publish']],
            'POST v1/readers/ban' => [['resource' => 'report'], ['role' => 'admin']],
            'GET v1/me/' => null,
            'GET v1/drafts/' => [['resource' => 'article', 'privilege' => 'edit']],
            'DELETE v1/articles/' => [['role' => 'editor'], ['resource' => 'article', 'privilege' => 'publish']],
            'DELETE v1/reports/' => [['role' => 'editor'], ['role' => 'admin']],
        ], $rules);
    }

    /**
     * The compiled container creates each rule with the constructor of the attribute, which checks the rule again
     * when the running container creates it. Passing the objects of the compiler on instead makes nette/di restore
     * them through Nette\PhpGenerator\Dumper::createObject(), an internal method that skips the constructor.
     */
    public function testTheCompiledContainerCreatesEachRuleWithItsConstructor(): void
    {
        $code = ContainerFactory::compile(self::NEWSROOM);

        $this->assertStringContainsString("new Tomaj\\NetteApi\\Attribute\\Authorize('admin', null, null)", $code);
        $this->assertStringContainsString("new Tomaj\\NetteApi\\Attribute\\Authorize(null, 'article', 'publish')", $code);
    }

    public function testAnEndpointFromRouteAttributesGetsItsRules(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
                - Tomaj\NetteApi\Test\Security\NewsroomPermission
                - Tomaj\NetteApi\Test\Security\NewsroomIdentities
                - Tomaj\NetteApi\Test\Security\Handlers\ArchiveHandler
            api:
                authorizations:
                    bearer: Tomaj\NetteApi\Authorization\BearerTokenAuthorization
            NEON);

        $this->assertSame([200, ['status' => 'archive']], self::call($container, 'GET', 'archive', null, 'token-of-rudo-the-reader'));
        $this->assertSame(403, self::call($container, 'GET', 'archive', null, 'token-of-nora-without-roles')[0]);
        $this->assertSame(401, self::call($container, 'GET', 'archive', null, null)[0]);
    }

    public function testAnEndpointOfAnotherExtensionBringsItsRules(): void
    {
        $extension = new NetteApiExtension();
        $extension->addEndpoint(new EndpointDefinition('GET', 1, 'audit', null, self::HANDLERS . '\WhoAmIHandler', BearerTokenAuthorization::class, null, 'the audit extension', authorize: [new Authorize(role: 'admin')]));
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
                - Tomaj\NetteApi\Test\Security\NewsroomIdentities
            api:
            NEON, $extension);

        $this->assertSame([200, ['id' => 1, 'roles' => ['admin']]], self::call($container, 'GET', 'audit', null, 'token-of-anna-the-admin'));
        $this->assertSame(403, self::call($container, 'GET', 'audit', null, 'token-of-emil-the-editor')[0]);
    }

    public function testRoleRulesNeedNoAuthorizatorService(): void
    {
        $container = ContainerFactory::create(self::endpoint('AdminReportHandler'));

        $this->assertSame(200, self::call($container, 'GET', 'newsroom', null, 'token-of-anna-the-admin')[0]);
        $this->assertSame(403, self::call($container, 'GET', 'newsroom', null, 'token-of-emil-the-editor')[0]);
    }

    /**
     * @return \Iterator<string, array{string, string, int}>
     */
    public static function chosenAuthorizators(): \Iterator
    {
        $two = "    open: Tomaj\\NetteApi\\Test\\Security\\NewsroomPermission\n    closed: Tomaj\\NetteApi\\Test\\Security\\ClosedPermission\n";
        yield 'a reference to the open one' => [$two, 'authorizator: @open', 200];
        yield 'a reference to the closed one' => [$two, 'authorizator: @closed', 403];
        yield 'a class' => ['', 'authorizator: Tomaj\NetteApi\Test\Security\NewsroomPermission', 200];
        yield 'a class wins over the only service' => ["    closed: Tomaj\\NetteApi\\Test\\Security\\ClosedPermission\n", 'authorizator: Tomaj\NetteApi\Test\Security\NewsroomPermission', 200];
        yield 'a statement' => ['', 'authorizator: Tomaj\NetteApi\Test\Security\ClosedPermission()', 403];
    }

    #[DataProvider('chosenAuthorizators')]
    public function testTheConfiguredAuthorizatorAnswersTheResourceRules(string $services, string $security, int $code): void
    {
        $container = ContainerFactory::create(self::endpoint('EditArticleHandler', $services, $security));

        $this->assertSame($code, self::call($container, 'GET', 'newsroom', null, 'token-of-emil-the-editor')[0]);
    }

    /**
     * Nette\Security\User takes its authorizator by type: the one of api.security must not become a second candidate.
     */
    public function testAnAuthorizatorClassBecomesOneServiceThatIsNotAutowired(): void
    {
        $container = ContainerFactory::create(self::endpoint('EditArticleHandler', '', 'authorizator: Tomaj\NetteApi\Test\Security\NewsroomPermission') . <<<'NEON'

                    - {method: POST, version: 1, package: newsroom, handler: Tomaj\NetteApi\Test\Security\Handlers\PublishArticleHandler, authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization}
            NEON);

        $this->assertInstanceOf(NewsroomPermission::class, $container->getService('api.authorizator'));
        $this->assertNull($container->getByType(Authorizator::class, false));
        $this->assertSame(['api.authorizator'], $container->findByType(Authorizator::class));
        $this->assertSame(200, self::call($container, 'POST', 'newsroom', null, 'token-of-clara-the-chief')[0]);
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function resolvers(): \Iterator
    {
        yield 'api.security.identityResolver as a class' => ['', 'identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities'];
        yield 'api.security.identityResolver as a statement' => ['', 'identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities()'];
        yield 'api.security.identityResolver as a reference' => ["    people:\n        factory: Tomaj\\NetteApi\\Test\\Security\\NewsroomIdentities\n        autowired: false\n", 'identityResolver: @people'];
        yield 'a service of the application' => ["    - Tomaj\\NetteApi\\Test\\Security\\NewsroomIdentities\n", ''];
    }

    #[DataProvider('resolvers')]
    public function testTheTokenAuthorizationsGetTheIdentityResolver(string $services, string $security): void
    {
        $neon = str_replace(['    - Tomaj\NetteApi\Test\Security\NewsroomIdentities' . "\n", 'WhoAmIHandler'], [$services, 'WhoAmIHandler'], self::endpoint('WhoAmIHandler', '', $security));
        $container = ContainerFactory::create($neon);

        $this->assertSame([200, ['id' => 2, 'roles' => ['editor']]], self::call($container, 'GET', 'newsroom', null, 'token-of-emil-the-editor'));
    }

    public function testWithoutAResolverATokenHasNoIdentityAndRulesAnswer401(): void
    {
        $neon = str_replace('    - Tomaj\NetteApi\Test\Security\NewsroomIdentities' . "\n", '', self::endpoint('AdminReportHandler'));
        $container = ContainerFactory::create($neon);

        $this->assertSame([401, ['status' => 'error', 'message' => 'Caller identity is not known']], self::call($container, 'GET', 'newsroom', null, 'token-of-anna-the-admin'));
    }

    public function testAnAuthorizationOfAnUnknownClassIsCheckedWhenTheContainerStarts(): void
    {
        $neon = <<<'NEON'
            services:
                editor: Tomaj\NetteApi\Test\Security\InterfaceTypedFactory::editor()
                shift: Tomaj\NetteApi\Test\Security\InterfaceTypedFactory::withoutIdentities()
            api:
                endpoints:
                    - {method: GET, version: 1, package: newsroom, handler: Tomaj\NetteApi\Test\Security\Handlers\AdminReportHandler, authorization: @%s}
            NEON;

        $container = ContainerFactory::create(sprintf($neon, 'editor'));
        $this->assertSame([403, ['status' => 'error', 'message' => 'Access denied']], self::call($container, 'GET', 'newsroom', null, null));

        $container = ContainerFactory::create(sprintf($neon, 'shift'));
        $this->expectException(\TypeError::class);
        $this->expectExceptionMessage(IdentityAuthorizationInterface::class);
        $container->getByType(ApiDecider::class);
    }

    public function testTheUserOfTheApplicationIsAnAuthorization(): void
    {
        $container = ContainerFactory::create(<<<'NEON'
            services:
                - Tomaj\NetteApi\Test\Security\MemoryUserStorage
                - Nette\Security\User
                - Tomaj\NetteApi\Test\Security\NewsroomPermission
            api:
                authorizations:
                    user: Tomaj\NetteApi\Authorization\NetteUserAuthorization
                defaults:
                    authorization: user
                endpoints:
                    - {method: POST, version: 1, package: articles, action: edit, handler: Tomaj\NetteApi\Test\Security\Handlers\EditArticleHandler}
                    - {method: GET, version: 1, package: me, handler: Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler}
            NEON);
        $user = $container->getByType(User::class);

        $this->assertSame([401, ['status' => 'error', 'message' => 'User is not logged in']], self::call($container, 'POST', 'articles', 'edit', null));

        $user->login(new SimpleIdentity(4, ['reader']));
        $this->assertSame([403, ['status' => 'error', 'message' => 'Access denied']], self::call($container, 'POST', 'articles', 'edit', null));
        $this->assertSame([200, ['id' => 4, 'roles' => ['reader']]], self::call($container, 'GET', 'me', null, null));

        $user->login(new SimpleIdentity(2, ['editor']));
        $this->assertSame([200, ['status' => 'edited']], self::call($container, 'POST', 'articles', 'edit', null));
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function wrongConfigurations(): \Iterator
    {
        $where = 'Endpoint GET /v1/newsroom (api.endpoints[0])';
        $rules = 'has role and ACL rules (#[Authorize] or the authorize key)';
        $bearer = 'authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization';

        yield 'rules and no authorization' => [
            self::endpoint('AdminReportHandler', authorization: ''),
            "$where $rules and no authorization, so nobody is known to check them against. Give it an authorization that knows the caller, for example a token authorization with api.security.identityResolver or " . NetteUserAuthorization::class . '.',
        ];
        yield 'rules and authorization: false' => [
            self::endpoint('WhoAmIHandler', authorization: 'authorization: false, authorize: {role: admin}'),
            "$where $rules and no authorization, so nobody is known",
        ];
        yield 'an authorization that knows no identity' => [
            self::endpoint('AdminReportHandler', authorization: 'authorization: Tomaj\NetteApi\Test\DI\Fixtures\IdentityAuthorization'),
            "$where $rules, but its authorization Tomaj\\NetteApi\\Test\\DI\\Fixtures\\IdentityAuthorization does not implement " . IdentityAuthorizationInterface::class . ', so it knows no roles of the caller. Use a token authorization with api.security.identityResolver, ' . NetteUserAuthorization::class . ', or implement the interface.',
        ];
        yield 'a named authorization that knows no identity' => [
            str_replace("api:\n", "api:\n    authorizations: {plain: Tomaj\\NetteApi\\Test\\DI\\Fixtures\\IdentityAuthorization}\n", self::endpoint('AdminReportHandler', authorization: 'authorization: plain')),
            'but its authorization Tomaj\NetteApi\Test\DI\Fixtures\IdentityAuthorization does not implement',
        ];
        yield 'a resource rule and no authorizator' => [
            self::endpoint('EditArticleHandler'),
            "$where has a rule for the resource 'article' and no service of type Nette\\Security\\Authorizator answers it. Register one in services (for example a Nette\\Security\\Permission with your roles and resources), or set api.security.authorizator.",
        ];
        yield 'a resource rule and two authorizators' => [
            self::endpoint('BanReaderHandler', "    open: Tomaj\\NetteApi\\Test\\Security\\NewsroomPermission\n    closed: Tomaj\\NetteApi\\Test\\Security\\ClosedPermission\n"),
            "$where has a rule for the resource 'report', and services 'open', 'closed' are all of type Nette\\Security\\Authorizator. Choose one, for example api: {security: {authorizator: @open}}.",
        ];
        yield 'a rule on a method' => [
            self::endpoint('RuleOnMethodHandler'),
            'Attribute #[Authorize] on method ' . RuleOnMethodHandler::class . '::handle() is ignored, the rules work only on the handler class. Move it above "class RuleOnMethodHandler".',
        ];
        yield 'an attribute that is no rule' => [
            self::endpoint('PrivilegeWithoutResourceHandler'),
            'Invalid #[Authorize] on ' . PrivilegeWithoutResourceHandler::class . " or on a parent class (An authorization rule needs a role or a resource, the privilege 'edit' alone says nothing.). Use for example #[Authorize(role: 'admin')] or #[Authorize(resource: 'article', privilege: 'edit')].",
        ];
        yield 'an attribute with a misspelled argument' => [
            self::endpoint('MisspelledRuleHandler'),
            'Invalid #[Authorize] on ' . MisspelledRuleHandler::class . " or on a parent class (Unknown named parameter \$roles). Use for example #[Authorize(role: 'admin')] or #[Authorize(resource: 'article', privilege: 'edit')].",
        ];
        yield 'a neon rule with only a privilege' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: {privilege: edit}"),
            "api.endpoints[0].authorize has the rule {privilege: 'edit'}, which is not valid: An authorization rule needs a role or a resource, the privilege 'edit' alone says nothing. Use for example authorize: {role: admin} or authorize: {resource: article, privilege: edit}; in a list of rules all of them must pass.",
        ];
        yield 'an empty rule' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: {}"),
            'api.endpoints[0].authorize has the rule {}, which is not valid: An authorization rule needs a role or a resource. Use for example authorize: {role: admin} or authorize: {resource: article, privilege: edit}; in a list of rules all of them must pass.',
        ];
        yield 'an empty list of rules' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: []"),
            'api.endpoints[0].authorize has the rule {}, which is not valid: An authorization rule needs a role or a resource.',
        ];
        yield 'rules that are all commented out' => [
            <<<'NEON'
                services:
                    - Tomaj\NetteApi\Misc\StaticTokenRepository(Tomaj\NetteApi\Test\Security\NewsroomIdentities::TOKENS)
                    - Tomaj\NetteApi\Test\Security\NewsroomIdentities
                api:
                    endpoints:
                        -
                            method: GET
                            version: 1
                            package: newsroom
                            handler: Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler
                            authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization
                            authorize:
                                # - {role: admin}
                NEON,
            'api.endpoints[0].authorize has the rule {}, which is not valid: An authorization rule needs a role or a resource.',
        ];
        yield 'a neon rule with an empty role' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: [{role: admin}, {role: '', resource: article}]"),
            "api.endpoints[0].authorize has the rule {role: '', resource: 'article'}, which is not valid: An authorization rule has an empty role.",
        ];
        yield 'authorize is no rule' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: admin"),
            "The item 'api › endpoints › 0 › authorize' expects to be list, 'admin' given. Use a rule or a list of rules, for example authorize: {role: admin} or authorize: [{role: editor}, {resource: article, privilege: edit}].",
        ];
        yield 'a list of names instead of rules' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: [admin]"),
            "The item 'api › endpoints › 0 › authorize › 0' expects to be array, 'admin' given. A rule is a map, for example {resource: article, privilege: edit}.",
        ];
        yield 'a typo in a rule' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: [{role: admin}, {resurce: article}]"),
            "Unexpected item 'api › endpoints › 0 › authorize › 1 › resurce', did you mean 'resource'? Allowed keys in api.endpoints[0].authorize[1]: role, resource, privilege.",
        ];
        yield 'a role that is no name' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: {role: 5}"),
            "The item 'api › endpoints › 0 › authorize › 0 › role' expects to be null or string, 5 given. Use the name of a role, for example role: admin.",
        ];
        yield 'a resource that is no name' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: {resource: [article]}"),
            'Use the name of a resource, for example resource: article.',
        ];
        yield 'a privilege that is no name' => [
            self::endpoint('WhoAmIHandler', authorization: "$bearer, authorize: {resource: article, privilege: [edit]}"),
            'Use the name of a privilege, for example privilege: edit.',
        ];
        yield 'a typo in api.security' => [
            "api:\n    security: {identityResolvr: App\\People}",
            "Unexpected item 'api › security › identityResolvr', did you mean 'identityResolver'? Allowed keys in api.security: identityResolver, authorizator.",
        ];
        yield 'api.security is no map' => [
            "api:\n    security: yes",
            'security is a map, for example security: {identityResolver: App\Api\TokenIdentityResolver}.',
        ];
        yield 'an identity resolver that is no service' => [
            "api:\n    security: {identityResolver: 5}",
            'Use a class implementing Tomaj\NetteApi\Authorization\IdentityResolverInterface, @serviceName, or a statement like App\MyClass(arguments).',
        ];
        yield 'an authorizator that is no service' => [
            "api:\n    security: {authorizator: [a]}",
            'Use a class implementing Nette\Security\Authorizator (for example Nette\Security\Permission), @serviceName, or a statement like App\MyClass(arguments).',
        ];
        yield 'an identity resolver of another type' => [
            "api:\n    security: {identityResolver: Tomaj\\NetteApi\\Handlers\\EchoHandler}",
            "Class 'Tomaj\\NetteApi\\Handlers\\EchoHandler' in api.security.identityResolver must implement Tomaj\\NetteApi\\Authorization\\IdentityResolverInterface",
        ];
        yield 'an authorizator of another type' => [
            "api:\n    security: {authorizator: Tomaj\\NetteApi\\Handlers\\EchoHandler}",
            "Class 'Tomaj\\NetteApi\\Handlers\\EchoHandler' in api.security.authorizator must implement Nette\\Security\\Authorizator",
        ];
        yield 'two identity resolvers' => [
            self::endpoint('WhoAmIHandler', '', 'identityResolver: Tomaj\NetteApi\Test\Security\NewsroomIdentities'),
            "api.security.identityResolver is set, but service '02' of type Tomaj\\NetteApi\\Authorization\\IdentityResolverInterface is registered in the services section too",
        ];
    }

    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationFailsWhenTheContainerIsCompiled(string $neon, string $message): void
    {
        try {
            ContainerFactory::compile($neon);
            $this->fail('The container was compiled.');
        } catch (InvalidConfigurationException $e) {
            // nette/schema joins the path of an item with non-breaking spaces
            $this->assertStringContainsString($message, str_replace("\u{a0}", ' ', $e->getMessage()));
        }
    }

    /**
     * One endpoint GET /v1/newsroom of a handler from the newsroom, behind a bearer token
     */
    private static function endpoint(string $handler, string $services = '', string $security = '', string $authorization = 'authorization: Tomaj\NetteApi\Authorization\BearerTokenAuthorization'): string
    {
        return "services:\n"
            . "    - Tomaj\\NetteApi\\Misc\\StaticTokenRepository(Tomaj\\NetteApi\\Test\\Security\\NewsroomIdentities::TOKENS)\n"
            . "    - Tomaj\\NetteApi\\Test\\Security\\NewsroomIdentities\n"
            . $services
            . "api:\n"
            . ($security === '' ? '' : "    security: {{$security}}\n")
            . "    endpoints:\n"
            . '        - {method: GET, version: 1, package: newsroom, handler: ' . self::HANDLERS . '\\' . $handler . ($authorization === '' ? '' : ', ' . $authorization) . '}';
    }
}
