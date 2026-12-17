<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\DI;

use Nette\DI\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Presenters\ApiPresenter;

/**
 * The deprecation of an endpoint (issue 203) written as #[DeprecatedEndpoint] and in neon with the same keys, and api.deprecation.gone.
 */
final class DeprecationExtensionTest extends TestCase
{
    private const string FULL = '2026-11-01 / 2027-06-30 / https://api.example.com/docs/migrate-v2 / GET /v2/users';

    private function deprecation(string $neon): ?Deprecation
    {
        $apis = ContainerFactory::create($neon)->getByType(ApiDecider::class)->getApis();
        $this->assertCount(1, $apis);
        return $apis[0]->getDeprecation();
    }

    private function endpoint(string $deprecation): string
    {
        return <<<NEON
            api:
                endpoints:
                    - {method: GET, version: 1, package: users, handler: Tomaj\NetteApi\Handlers\EchoHandler, deprecation: {$deprecation}}
            NEON;
    }

    private function expected(): Deprecation
    {
        return new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');
    }

    public function testTheNeonKeysAreTheOnesOfTheAttribute(): void
    {
        $deprecation = $this->deprecation($this->endpoint("{since: '2026-11-01', sunset: '2027-06-30', link: 'https://api.example.com/docs/migrate-v2', replacement: 'GET /v2/users'}"));

        $this->assertEquals($this->expected(), $deprecation);
    }

    public function testTheAttributeGivesTheSameDeprecationOnEveryRouteOfTheClass(): void
    {
        $container = ContainerFactory::create("api:\n    discovery: {paths: [" . __DIR__ . '/Discovery/Deprecated]}');

        $apis = $container->getByType(ApiDecider::class)->getApis();

        $this->assertSame(['v1/users/', 'v1/users/create', 'v2/users/'], array_map(static fn (Api $api): string => $api->getEndpoint()->getUrl(), $apis));
        $this->assertEquals($this->expected(), $apis[0]->getDeprecation());
        $this->assertEquals($this->expected(), $apis[1]->getDeprecation());
        $this->assertNull($apis[2]->getDeprecation(), 'another class has none');
    }

    public function testAnUnquotedNeonDateMeansMidnightUtcInAnyTimeZoneOfPhp(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('America/Los_Angeles');
        try {
            $deprecation = $this->deprecation($this->endpoint('{since: 2026-11-01, sunset: 2027-06-30}'));
        } finally {
            date_default_timezone_set($zone);
        }

        $this->assertInstanceOf(Deprecation::class, $deprecation);
        $this->assertSame(['@1793491200'], $deprecation->headers()['Deprecation']);
        $this->assertSame(['Wed, 30 Jun 2027 00:00:00 GMT'], $deprecation->headers()['Sunset']);
    }

    public function testAnUnquotedNeonDateWithATimeAndAnOffsetIsKept(): void
    {
        $deprecation = $this->deprecation($this->endpoint('{since: 2026-11-01 12:00:00 +02:00}'));

        $this->assertInstanceOf(Deprecation::class, $deprecation);
        $this->assertSame(['@1793527200'], $deprecation->headers()['Deprecation']);
    }

    public function testAnEndpointWithoutItHasNone(): void
    {
        $this->assertNull($this->deprecation("api:\n    endpoints:\n        - {method: GET, version: 1, package: users, handler: " . EchoHandler::class . '}'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNeon(): iterable
    {
        yield 'since is missing' => ['{sunset: 2027-06-30}', 'is missing. A deprecation needs since, for example deprecation: {since: 2026-11-01, sunset: 2027-06-30}.'];
        yield 'an unknown key' => ["{since: 2026-11-01, gone: true}", "Allowed keys in api.endpoints[0].deprecation: since, sunset, link, replacement."];
        yield 'a wrong date' => ["{since: 'soon'}", "Invalid api.endpoints[0].deprecation: The since 'soon' is not a date."];
        yield 'sunset before since' => ["{since: 2026-11-01, sunset: 2026-10-01}", 'Invalid api.endpoints[0].deprecation: The sunset '];
        yield 'a wrong link' => ["{since: 2026-11-01, link: 'migrate.html'}", "Invalid api.endpoints[0].deprecation: The link 'migrate.html' is not an absolute http(s) URL"];
        yield 'a wrong replacement' => ["{since: 2026-11-01, replacement: 'v2'}", "Invalid api.endpoints[0].deprecation: The replacement 'v2' is neither a path"];
        yield 'a number' => ['{since: 20261101}', 'expects to be string|DateTimeInterface, 20261101 given. Use a date, for example since: 2026-11-01'];
    }

    #[DataProvider('invalidNeon')]
    public function testAWrongValueFailsWhenTheContainerIsCompiledWithAFix(string $deprecation, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        ContainerFactory::compile($this->endpoint($deprecation));
    }

    public function testTheAttributeNeedsARouteLikeTheOtherAttributes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('has #[DeprecatedEndpoint] but no route attribute, so it defines no endpoint and #[DeprecatedEndpoint] is ignored.');
        ContainerFactory::compile("api:\n    discovery: {paths: [" . __DIR__ . '/Discovery/DeprecatedNoRoute]}');
    }

    public function testTheAttributeWorksOnTheClassOnly(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Attribute #[DeprecatedEndpoint] on method Tomaj\NetteApi\Test\DI\Discovery\DeprecatedOnMethod\Handler::handle() is ignored');
        ContainerFactory::compile("api:\n    discovery: {paths: [" . __DIR__ . '/Discovery/DeprecatedOnMethod]}');
    }

    public function testAWrongAttributeValueFailsWithTheReason(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("Invalid endpoint attribute on Tomaj\NetteApi\Test\DI\Discovery\DeprecatedBadDate\Handler (The sunset '2026-10-01T00:00:00+00:00' is before since '2026-11-01T00:00:00+00:00'.");
        ContainerFactory::compile("api:\n    discovery: {paths: [" . __DIR__ . '/Discovery/DeprecatedBadDate]}');
    }

    public function testGoneIsOffByDefaultAndTurnedOnInNeon(): void
    {
        $default = ContainerFactory::create("api:\n    endpoints: []");
        $on = ContainerFactory::create("api:\n    deprecation: {gone: true}");

        $this->assertFalse($this->gone($default->getService('api.presenter')));
        $this->assertTrue($this->gone($on->getService('api.presenter')));
    }

    public function testGoneNeedsABoolean(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Use true to answer 410 Gone from the sunset date of an endpoint, or false (the default) to only announce it.');
        ContainerFactory::compile("api:\n    deprecation: {gone: sometimes}");
    }

    public function testAnUnknownKeyOfTheSectionListsTheAllowedOnes(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Allowed keys in api.deprecation: gone.');
        ContainerFactory::compile("api:\n    deprecation: {after: 1}");
    }

    private function gone(ApiPresenter $presenter): bool
    {
        return (bool) new \ReflectionProperty(ApiPresenter::class, 'goneAfterSunset')->getValue($presenter);
    }
}
