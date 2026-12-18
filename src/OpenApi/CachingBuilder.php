<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\OpenApi;

use Nette\Http\IResponse;
use Tomaj\NetteApi\Caching\CachingConfig;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Output\AbstractOutput;

/**
 * Adds the caching headers, 304 and 412 to the responses of an operation, from AbstractOutput::documentCaching()
 * and api: caching:
 *
 * @internal used by PathBuilder
 */
final readonly class CachingBuilder
{
    public function __construct(private CachingConfig $config)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $responses
     * @return array<int, array<string, mixed>>
     */
    public function build(ApiHandlerInterface $handler, string $method, array $responses): array
    {
        $read = in_array($method, ['GET', 'HEAD'], true);
        $declared = [];
        foreach ($handler->outputs() as $output) {
            if ($output instanceof AbstractOutput && $output->getCachingHeaders() !== null) {
                $declared[$output->getCode()] = $output->getCachingHeaders();
            }
        }

        $notModified = $preconditionFailed = false;
        foreach ($responses as $code => $response) {
            if ($code < 200 || $code > 299) {
                continue;
            }
            $caching = $declared[$code] ?? null;
            $etag = ($caching->etag ?? false) || ($read && $code === IResponse::S200_OK && $this->config->autoETag);
            $lastModified = $caching->lastModified ?? false;
            $cacheControl = $caching->cacheControl ?? $this->config->defaultCacheControl;

            $headers = [];
            if ($etag) {
                $headers['ETag'] = self::header('Version of the returned data, send it back in If-None-Match or If-Match');
            }
            if ($lastModified) {
                $headers['Last-Modified'] = self::header('When the data changed, send it back in If-Modified-Since');
            }
            if ($cacheControl !== null) {
                $headers['Cache-Control'] = self::header('How the response may be cached, RFC 9111', (string) $cacheControl);
            }
            if ($headers === []) {
                continue;
            }
            $existing = is_array($response['headers'] ?? null) ? $response['headers'] : [];
            $responses[$code]['headers'] = $existing + $headers;

            $notModified = $notModified || ($read && $code === IResponse::S200_OK && ($etag || $lastModified));
            $preconditionFailed = $preconditionFailed || (!$read && isset($caching) && $caching->etag);
        }

        if ($notModified) {
            $responses[IResponse::S304_NotModified] ??= ['description' => 'Not modified, the client has the current version already (no body)'];
        }
        if ($preconditionFailed) {
            $responses[IResponse::S412_PreconditionFailed] ??= ['description' => 'Precondition failed: If-Match does not name the current version'];
        }

        return $responses;
    }

    /**
     * @return array<string, mixed>
     */
    private static function header(string $description, ?string $example = null): array
    {
        $schema = ['type' => 'string'];
        if ($example !== null) {
            $schema['default'] = $example;
        }

        return ['description' => $description, 'schema' => $schema];
    }
}
