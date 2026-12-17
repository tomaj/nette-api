<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Authorization;

use Nette\Security\IIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\TokenAuthorization;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\Test\Security\NewsroomIdentities;

/**
 * Issue 208: a token authorization finds the Nette Security identity of its token through an IdentityResolverInterface.
 */
final class TokenIdentityTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_GET = [];
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = [];
        $_COOKIE = [];
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function tokenAuthorizations(): \Iterator
    {
        yield 'bearer' => ['bearer'];
        yield 'header' => ['header'];
        yield 'query' => ['query'];
        yield 'cookie' => ['cookie'];
    }

    private static function create(string $kind, ?NewsroomIdentities $identities): TokenAuthorization
    {
        $tokens = new StaticTokenRepository(NewsroomIdentities::TOKENS);
        $ip = new StaticIpDetector('203.0.113.9');
        return match ($kind) {
            'bearer' => new BearerTokenAuthorization($tokens, $ip, $identities),
            'header' => new HeaderApiKeyAuthentication('X-Api-Key', $tokens, $ip, $identities),
            'query' => new QueryApiKeyAuthentication('api_key', $tokens, $ip, $identities),
            'cookie' => new CookieApiKeyAuthentication('api_key', $tokens, $ip, $identities),
        };
    }

    private static function send(string $kind, string $token): void
    {
        match ($kind) {
            'bearer' => $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token,
            'header' => $_SERVER['HTTP_X_API_KEY'] = $token,
            'query' => $_GET['api_key'] = $token,
            'cookie' => $_COOKIE['api_key'] = $token,
        };
    }

    #[DataProvider('tokenAuthorizations')]
    public function testTheIdentityOfAnAcceptedTokenIsResolved(string $kind): void
    {
        $identities = new NewsroomIdentities();
        $authorization = self::create($kind, $identities);
        $this->assertInstanceOf(IdentityAuthorizationInterface::class, $authorization);
        $this->assertNull($authorization->getSecurityIdentity(), 'nobody was asked yet');

        self::send($kind, 'token-of-emil-the-editor');
        $this->assertTrue($authorization->authorized());
        $identity = $authorization->getSecurityIdentity();
        $this->assertInstanceOf(IIdentity::class, $identity);
        $this->assertSame(2, $identity->getId());
        $this->assertSame(['editor'], $identity->getRoles());
        $this->assertSame('token-of-emil-the-editor', $authorization->getIdentity(), 'the rate limit still counts by the token');
        $this->assertSame(['token-of-emil-the-editor'], $identities->asked);
    }

    #[DataProvider('tokenAuthorizations')]
    public function testARefusedTokenIsNotResolvedAndClearsTheIdentity(string $kind): void
    {
        $identities = new NewsroomIdentities();
        $authorization = self::create($kind, $identities);
        self::send($kind, 'token-of-anna-the-admin');
        $this->assertTrue($authorization->authorized());
        $this->assertInstanceOf(IIdentity::class, $authorization->getSecurityIdentity());

        self::send($kind, 'token-that-nobody-has');
        $this->assertFalse($authorization->authorized());
        $this->assertNull($authorization->getSecurityIdentity());
        $this->assertSame(['token-of-anna-the-admin'], $identities->asked, 'the resolver is asked only for tokens the repository accepted');
    }

    #[DataProvider('tokenAuthorizations')]
    public function testAValidTokenThatBelongsToNobodyStillPasses(string $kind): void
    {
        $authorization = self::create($kind, new NewsroomIdentities());
        self::send($kind, 'token-of-the-printer');

        $this->assertTrue($authorization->authorized());
        $this->assertNull($authorization->getSecurityIdentity());
        $this->assertSame('token-of-the-printer', $authorization->getIdentity());
    }

    #[DataProvider('tokenAuthorizations')]
    public function testWithoutAResolverThereIsNoSecurityIdentity(string $kind): void
    {
        $authorization = self::create($kind, null);
        self::send($kind, 'token-of-anna-the-admin');

        $this->assertTrue($authorization->authorized());
        $this->assertNull($authorization->getSecurityIdentity());
        $this->assertSame('token-of-anna-the-admin', $authorization->getIdentity());
    }
}
