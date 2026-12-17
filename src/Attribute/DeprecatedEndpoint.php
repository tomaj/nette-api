<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Attribute;

use Tomaj\NetteApi\Deprecation\Deprecation;

/**
 * Announces to the clients that every endpoint of the handler class ends: its responses carry the Deprecation (RFC 9745),
 * Sunset (RFC 8594) and Link headers, and OpenAPI, the console and the listing show the dates.
 *
 *     #[DeprecatedEndpoint(since: '2026-11-01', sunset: '2027-06-30',
 *         link: 'https://api.example.com/docs/migrate-v2', replacement: 'GET /v2/users')]
 *
 * Not PHP's own #[\Deprecated] (PHP 8.4), which warns the developers who call a function: this is a notice for the clients of the HTTP API.
 * The same keys work in neon as api.endpoints[].deprecation. A handler whose deprecated() returns true without this attribute
 * is only marked in OpenAPI, the console and the listing, and sends no header, because a Deprecation header needs a date.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class DeprecatedEndpoint
{
    public Deprecation $deprecation;

    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(string $since, ?string $sunset = null, ?string $link = null, ?string $replacement = null)
    {
        $this->deprecation = new Deprecation($since, $sunset, $link, $replacement);
    }
}
