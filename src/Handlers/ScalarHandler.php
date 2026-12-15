<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

/**
 * API documentation page with Scalar (https://scalar.com), loaded from a CDN unless you set scriptUrl.
 */
class ScalarHandler extends OpenApiUiHandler
{
    public const string SCRIPT_URL = 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.88.1/dist/browser/standalone.js';

    public const string SCRIPT_INTEGRITY = 'sha384-/+P8jAh6vXrxoFm7hw4aezGHEyd1vRk5Q6zlQPwIkx+pM359uX7HyU9Js/ZnaqQb';

    #[\Override]
    public function description(): string
    {
        return 'API documentation with Scalar';
    }

    #[\Override]
    protected function defaultScriptUrl(): string
    {
        return self::SCRIPT_URL;
    }

    #[\Override]
    protected function defaultScriptIntegrity(): string
    {
        return self::SCRIPT_INTEGRITY;
    }

    #[\Override]
    protected function body(string $specUrl, string $script): string
    {
        return sprintf('<script id="api-reference" data-url="%s"></script>' . "\n%s", $specUrl, $script);
    }
}
