<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\BasicAuthentication;
use Tomaj\NetteApi\Authorization\BearerTokenAuthorization;
use Tomaj\NetteApi\Authorization\CookieApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\HeaderApiKeyAuthentication;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Authorization\QueryApiKeyAuthentication;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Misc\StaticIpDetector;
use Tomaj\NetteApi\Misc\StaticTokenRepository;
use Tomaj\NetteApi\OpenApi\SecuritySchemeBuilder;
use Tomaj\NetteApi\Test\Handler\TestHandler;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;
use Tomaj\NetteApi\Test\Security\GivenCaller;

final class SecuritySchemeBuilderTest extends TestCase
{
    /**
     * @return \Iterator<string, array{ApiAuthorizationInterface, array<string, array<string, string>>}>
     */
    public static function provideAuthorizations(): \Iterator
    {
        $tokenRepository = new StaticTokenRepository();
        $ipDetector = new StaticIpDetector('127.0.0.1');
        yield 'basic' => [new BasicAuthentication([], ApiFixtures::request()), ['Basic' => ['type' => 'http', 'scheme' => 'basic']]];
        yield 'bearer' => [new BearerTokenAuthorization($tokenRepository, $ipDetector), ['Bearer' => ['type' => 'http', 'scheme' => 'bearer']]];
        yield 'query' => [new QueryApiKeyAuthentication('api_key', $tokenRepository, $ipDetector), ['api_key__query__api_key' => ['type' => 'apiKey', 'in' => 'query', 'name' => 'api_key']]];
        yield 'header' => [new HeaderApiKeyAuthentication('X-API-Key', $tokenRepository, $ipDetector), ['api_key__header__x_api_key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key']]];
        yield 'cookie' => [new CookieApiKeyAuthentication('api-token', $tokenRepository, $ipDetector), ['api_key__cookie__api_token' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'api-token']]];
    }

    /**
     * The authorizations rules can be added to, with the schemes provideAuthorizations() expects of them
     *
     * @return \Iterator<string, array{IdentityAuthorizationInterface, array<string, array<string, string>>}>
     */
    public static function provideAuthorizationsThatKnowTheCaller(): \Iterator
    {
        foreach (self::provideAuthorizations() as $name => [$authorization, $expectedScheme]) {
            if ($authorization instanceof IdentityAuthorizationInterface) {
                yield $name => [$authorization, $expectedScheme];
            }
        }
    }

    /**
     * @param array<string, array<string, string>> $expectedScheme
     */
    #[DataProvider('provideAuthorizations')]
    public function testSchemeAndRequirement(ApiAuthorizationInterface $authorization, array $expectedScheme): void
    {
        $builder = new SecuritySchemeBuilder();
        $this->assertSame($expectedScheme, $builder->build([$this->createApi($authorization)]));
        $this->assertSame([[array_key_first($expectedScheme) => []]], $builder->buildRequirement($authorization));
    }

    public function testNoAuthorizationHasNoScheme(): void
    {
        $builder = new SecuritySchemeBuilder();
        $this->assertSame([], $builder->build([$this->createApi(new NoAuthorization())]));
        $this->assertNull($builder->buildRequirement(new NoAuthorization()));
    }

    public function testSchemesAreDeduplicated(): void
    {
        $tokenRepository = new StaticTokenRepository();
        $ipDetector = new StaticIpDetector('127.0.0.1');
        $schemes = new SecuritySchemeBuilder()->build([
            $this->createApi(new BearerTokenAuthorization($tokenRepository, $ipDetector)),
            $this->createApi(new NoAuthorization()),
            $this->createApi(new HeaderApiKeyAuthentication('X-Key', $tokenRepository, $ipDetector)),
            $this->createApi(new BearerTokenAuthorization($tokenRepository, $ipDetector)),
            $this->createApi(new HeaderApiKeyAuthentication('x_key', $tokenRepository, $ipDetector)),
        ]);

        $this->assertSame(['Bearer', 'api_key__header__x_key'], array_keys($schemes));
        $this->assertSame('x_key', $schemes['api_key__header__x_key']['name']); // last one wins
    }

    /**
     * Issue 208: role and ACL rules do not change how the caller signs in, the scheme is the one of the authorization they wrap
     */
    #[DataProvider('provideAuthorizationsThatKnowTheCaller')]
    public function testRulesKeepTheSchemeOfTheAuthorizationTheyWrap(IdentityAuthorizationInterface $authorization, array $expectedScheme): void
    {
        $acl = new AclAuthorization($authorization, [new Authorize(role: 'admin')]);
        $builder = new SecuritySchemeBuilder();

        $this->assertSame($expectedScheme, $builder->build([$this->createApi($acl)]));
        $this->assertSame([[array_key_first($expectedScheme) => []]], $builder->buildRequirement($acl));
    }

    public function testAnOwnBuilderGetsTheAuthorizationThatReadsTheCredentials(): void
    {
        $builder = new class extends SecuritySchemeBuilder {
            /** @var list<class-string> */
            public array $asked = [];

            protected function createScheme(ApiAuthorizationInterface $authorization): array
            {
                $this->asked[] = $authorization::class;
                return [];
            }
        };
        $acl = new AclAuthorization(new GivenCaller(true, null), [new Authorize(role: 'admin')]);

        $builder->build([$this->createApi($acl)]);
        $builder->buildRequirement($acl);

        $this->assertSame([GivenCaller::class, GivenCaller::class], $builder->asked);
    }

    public function testRequirementContainsAllSchemesOfAuthorization(): void
    {
        $builder = new class extends SecuritySchemeBuilder {
            protected function createScheme(ApiAuthorizationInterface $authorization): array
            {
                return ['First' => ['type' => 'http', 'scheme' => 'basic'], 'Second' => ['type' => 'http', 'scheme' => 'bearer']];
            }
        };

        $this->assertSame([['First' => [], 'Second' => []]], $builder->buildRequirement(new NoAuthorization()));
    }

    private function createApi(ApiAuthorizationInterface $authorization): Api
    {
        return new Api(new EndpointIdentifier('GET', '1', 'test'), new TestHandler(), $authorization);
    }
}
