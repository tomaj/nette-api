<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\OpenApi;

use Nette\DI\Container;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\OpenApi\SchemaRegistry;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Caching\CacheControl;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\OpenApiHandler;
use Tomaj\NetteApi\OpenApi\OpenApiExporter;
use Tomaj\NetteApi\OpenApi\PathBuilder;
use Tomaj\NetteApi\Output\JsonOutput;
use Tomaj\NetteApi\Output\OutputInterface;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ApiFixtures;
use Tomaj\NetteApi\Test\OpenApi\Fixtures\ConfigurableHandler;

/**
 * Issue 202: OpenAPI documents the ETag, Last-Modified and Cache-Control headers, the 304 and the 412
 */
final class CachingBuilderTest extends TestCase
{
    private const string SCHEMA = '{"type": "object"}';

    public function testWithoutDeclaredCachingAndConfigTheSpecIsAsBefore(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)]);

        $this->assertSame([500, 200], array_keys($responses));
        $this->assertArrayNotHasKey('headers', $responses[200]);
    }

    public function testAReadWithValidatorsHasTheHeadersAndA304(): void
    {
        $output = new JsonOutput(200, self::SCHEMA)->documentCaching(etag: true, lastModified: true, cacheControl: CacheControl::private()->maxAge(60));

        $responses = $this->responses('GET', [$output]);

        $this->assertSame([500, 200, 304], array_keys($responses));
        $this->assertSame([
            'ETag' => ['description' => 'Version of the returned data, send it back in If-None-Match or If-Match', 'schema' => ['type' => 'string']],
            'Last-Modified' => ['description' => 'When the data changed, send it back in If-Modified-Since', 'schema' => ['type' => 'string']],
            'Cache-Control' => ['description' => 'How the response may be cached, RFC 9111', 'schema' => ['type' => 'string', 'default' => 'private, max-age=60']],
        ], $responses[200]['headers']);
        $this->assertSame(['description' => 'Not modified, the client has the current version already (no body)'], $responses[304]);
    }

    #[DataProvider('oneValidator')]
    public function testOneValidatorIsEnoughForA304(bool $etag, bool $lastModified, string $header): void
    {
        $responses = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)->documentCaching($etag, $lastModified)]);

        $this->assertSame([$header], array_keys($responses[200]['headers']));
        $this->assertArrayHasKey(304, $responses);
    }

    /**
     * @return iterable<string, array{bool, bool, string}>
     */
    public static function oneValidator(): iterable
    {
        yield 'ETag' => [true, false, 'ETag'];
        yield 'date' => [false, true, 'Last-Modified'];
    }

    public function testCacheControlAloneHasNo304(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)->documentCaching(etag: false, cacheControl: CacheControl::public())]);

        $this->assertSame(['Cache-Control'], array_keys($responses[200]['headers']));
        $this->assertArrayNotHasKey(304, $responses);
    }

    public function testAWriteWithAnETagHasA412AndNo304(): void
    {
        $responses = $this->responses('PUT', [new JsonOutput(200, self::SCHEMA)->documentCaching()]);

        $this->assertSame([500, 200, 412], array_keys($responses));
        $this->assertSame(['description' => 'Precondition failed: If-Match does not name the current version'], $responses[412]);
    }

    public function testAnOwnDescriptionOfThe304AndThe412IsKept(): void
    {
        $read = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)->documentCaching(), new JsonOutput(304, self::SCHEMA, 'Still the same list')]);
        $write = $this->responses('PUT', [new JsonOutput(200, self::SCHEMA)->documentCaching(), new JsonOutput(412, self::SCHEMA, 'Somebody was faster')]);

        $this->assertSame('Still the same list', $read[304]['description']);
        $this->assertSame('Somebody was faster', $write[412]['description']);
    }

    public function testADeclaredErrorResponseGetsNoCachingHeaders(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(404, self::SCHEMA)->documentCaching(), new JsonOutput(200, self::SCHEMA)], new CachingConfig('no-store'));

        $this->assertArrayNotHasKey('headers', $responses[404]);
        $this->assertArrayNotHasKey('headers', $responses[500]);
    }

    public function testTheConfigurationDocumentsTheDefaultAndTheAutomaticETag(): void
    {
        $config = new CachingConfig('no-store', true);

        $read = $this->responses('HEAD', [new JsonOutput(200, self::SCHEMA), new JsonOutput(201, self::SCHEMA)], $config);
        $this->assertSame(['ETag', 'Cache-Control'], array_keys($read[200]['headers']));
        $this->assertSame('no-store', $read[200]['headers']['Cache-Control']['schema']['default']);
        $this->assertSame(['Cache-Control'], array_keys($read[201]['headers']));
        $this->assertArrayHasKey(304, $read);

        $write = $this->responses('POST', [new JsonOutput(200, self::SCHEMA)], $config);
        $this->assertSame(['Cache-Control'], array_keys($write[200]['headers']));
        $this->assertArrayNotHasKey(304, $write);
        $this->assertArrayNotHasKey(412, $write);
    }

    public function testAResponseWithoutCachingDoesNotHideTheHeadersOfALaterOne(): void
    {
        $responses = $this->responses('POST', [new JsonOutput(200, self::SCHEMA), new JsonOutput(201, self::SCHEMA)->documentCaching()]);

        $this->assertArrayNotHasKey('headers', $responses[200]);
        $this->assertSame(['ETag'], array_keys($responses[201]['headers']));
    }

    public function testASecondOutputOfOneStatusCodeKeepsWhatTheFirstDeclares(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)->documentCaching(), new JsonOutput(200, self::SCHEMA, 'Empty list')]);

        $this->assertSame(['ETag'], array_keys($responses[200]['headers']));
    }

    /** any 2xx gets the default, up to the last one */
    public function testTheDefaultIsDocumentedForEverySuccessCode(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(299, self::SCHEMA)], new CachingConfig('no-store'));

        $this->assertSame(['Cache-Control'], array_keys($responses[299]['headers']));
    }

    public function testADeclaredCacheControlWinsOverTheDefault(): void
    {
        $responses = $this->responses('GET', [new JsonOutput(200, self::SCHEMA)->documentCaching(etag: false, cacheControl: CacheControl::private())], new CachingConfig('no-store'));

        $this->assertSame('private', $responses[200]['headers']['Cache-Control']['schema']['default']);
    }

    public function testTheExporterAndTheOpenApiHandlerPassTheConfigurationToTheSpec(): void
    {
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', '1', 'users'), new ConfigurableHandler(outputs: [new JsonOutput(200, self::SCHEMA)]), new NoAuthorization());
        $config = new CachingConfig(autoETag: true);

        $exported = new OpenApiExporter($decider, ApiFixtures::apiLink(), baseUrl: ApiFixtures::HOST_URL, caching: $config)->spec('1');

        $handler = new OpenApiHandler($decider, ApiFixtures::apiLink(), new Request(new UrlScript(ApiFixtures::HOST_URL . '/')), caching: $config);
        $handler->setEndpointIdentifier(new EndpointIdentifier('GET', '1', 'openapi'));
        $served = $handler->handle(['format' => 'json']);
        $this->assertInstanceOf(JsonApiResponse::class, $served);

        foreach ([$exported, $served->getPayload()] as $spec) {
            $this->assertStringContainsString('"ETag"', (string) json_encode($spec));
            $this->assertStringContainsString('"304"', (string) json_encode($spec));
        }
    }

    /**
     * @param list<OutputInterface> $outputs
     * @return array<int, array<string, mixed>>
     */
    private function responses(string $method, array $outputs, ?CachingConfig $config = null): array
    {
        $api = new Api(new EndpointIdentifier($method, '1', 'users'), new ConfigurableHandler(outputs: $outputs), new NoAuthorization());

        return new PathBuilder(caching: $config)->buildOperation($api, new SchemaRegistry())['responses'];
    }
}
