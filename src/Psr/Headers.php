<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Psr\Http\Message\ResponseInterface as PsrResponse;

/**
 * @internal
 */
final class Headers
{
    /**
     * Puts headers before the ones the response has, so the middleware that wraps another one adds its headers
     * where the single presenter of 3.x sent them: in the order the request went through the pipeline.
     * A header the response has already keeps its values after the new ones.
     *
     * @param array<string, list<string>> $headers
     */
    public static function prepend(PsrResponse $response, array $headers): PsrResponse
    {
        $headers = array_filter($headers, static fn (array $values): bool => $values !== []);
        if ($headers === []) {
            return $response;
        }

        $existing = [];
        foreach ($response->getHeaders() as $name => $values) {
            $existing[strtolower((string) $name)] = ['name' => (string) $name, 'values' => $values];
            $response = $response->withoutHeader((string) $name);
        }
        foreach ($headers as $name => $values) {
            $response = $response->withHeader($name, array_merge($values, $existing[strtolower($name)]['values'] ?? []));
            unset($existing[strtolower($name)]);
        }
        foreach ($existing as ['name' => $name, 'values' => $values]) {
            $response = $response->withHeader($name, $values);
        }
        return $response;
    }
}
