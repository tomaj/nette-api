<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Middleware\CorsMiddleware;
use Tomaj\NetteApi\Misc\CorsOriginPolicy;

/**
 * The CORS headers of 3.x as a middleware; PATCH is in the methods header (NEA-7, GitHub issue 209 pipeline).
 */
final class CorsMiddlewareTest extends TestCase
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $expected
     */
    #[DataProvider('modes')]
    public function testEachModeSendsItsHeaders(string $mode, array $headers, array $expected): void
    {
        $response = new CorsMiddleware($mode)->process(Support::request($headers), Support::handler());

        $actual = [];
        foreach ($response->getHeaders() as $name => $values) {
            $actual[$name] = implode(', ', $values);
        }
        $this->assertSame($expected + ['X-Own' => 'yes'], $actual);
    }

    /**
     * @return array<string, array{string, array<string, string>, array<string, string>}>
     */
    public static function modes(): array
    {
        $methods = 'POST, DELETE, PUT, PATCH, GET, OPTIONS';
        return [
            'off' => ['off', [], ['Access-Control-Allow-Methods' => $methods]],
            'any origin' => ['*', [], ['Access-Control-Allow-Methods' => $methods, 'Access-Control-Allow-Origin' => '*']],
            'one origin' => ['https://app.example.com', [], ['Access-Control-Allow-Methods' => $methods, 'Access-Control-Allow-Origin' => 'https://app.example.com']],
            'reflect the referer' => ['reflect-unsafe', ['Referer' => 'https://app.example.com:8443/page?x=1'], [
                'Access-Control-Allow-Methods' => $methods,
                'Vary' => 'Origin, Referer',
                'Access-Control-Allow-Origin' => 'https://app.example.com:8443',
                'Access-Control-Allow-Credentials' => 'true',
            ]],
            'reflect the referer on the default port' => ['reflect-unsafe', ['Referer' => 'http://app.example.com:80/'], [
                'Access-Control-Allow-Methods' => $methods,
                'Vary' => 'Origin, Referer',
                'Access-Control-Allow-Origin' => 'http://app.example.com',
                'Access-Control-Allow-Credentials' => 'true',
            ]],
            'reflect without a referer' => ['reflect-unsafe', [], ['Access-Control-Allow-Methods' => $methods, 'Vary' => 'Origin, Referer']],
            'reflect a referer without a host' => ['reflect-unsafe', ['Referer' => '/relative'], ['Access-Control-Allow-Methods' => $methods, 'Vary' => 'Origin, Referer']],
            'reflect an empty referer' => ['reflect-unsafe', ['Referer' => ''], ['Access-Control-Allow-Methods' => $methods, 'Vary' => 'Origin, Referer']],
        ];
    }

    public function testThePolicyDecidesInsteadOfTheMode(): void
    {
        $policy = new class implements CorsOriginPolicy {
            public ?string $origin = 'unset';

            public function headers(?string $requestOrigin): array
            {
                $this->origin = $requestOrigin;
                return ['Access-Control-Allow-Origin' => 'https://allowed.example.com', 'Vary' => 'Origin'];
            }
        };

        $response = new CorsMiddleware('*', $policy)->process(Support::request(['Origin' => 'https://evil.example.com']), Support::handler());

        $this->assertSame('https://evil.example.com', $policy->origin);
        $this->assertSame(['https://allowed.example.com'], $response->getHeader('Access-Control-Allow-Origin'));
        $this->assertSame(['Origin'], $response->getHeader('Vary'));
        $this->assertSame(['POST, DELETE, PUT, PATCH, GET, OPTIONS'], $response->getHeader('Access-Control-Allow-Methods'));
    }

    public function testTheCorsHeadersComeBeforeTheOnesOfTheAnswer(): void
    {
        $response = new CorsMiddleware('*')->process(Support::request(), Support::handler());

        $this->assertSame(['Access-Control-Allow-Methods', 'Access-Control-Allow-Origin', 'X-Own'], array_keys($response->getHeaders()));
    }
}
