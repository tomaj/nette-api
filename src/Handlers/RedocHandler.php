<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

/**
 * API documentation page with Redoc (https://redocly.com/redoc), loaded from a CDN unless you set scriptUrl.
 */
class RedocHandler extends OpenApiUiHandler
{
    public const string SCRIPT_URL = 'https://cdn.jsdelivr.net/npm/redoc@3.4.1/bundles/redoc.standalone.js';

    public const string SCRIPT_INTEGRITY = 'sha384-HPATjpIiwv385zekFrf5Iz+s6tkk0zOmUjtM5CAV7L7Nsc+Y2lIcz8Yk2beZ+VJV';

    #[\Override]
    public function description(): string
    {
        return 'API documentation with Redoc';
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
    protected function scriptIsModule(): bool
    {
        return true;
    }

    #[\Override]
    protected function body(string $specUrl, string $script): string
    {
        return sprintf('<redoc spec-url="%s"></redoc>' . "\n%s", $specUrl, $script);
    }
}
