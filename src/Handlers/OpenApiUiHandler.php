<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Handlers;

use Nette\Http\IResponse;
use Tomaj\NetteApi\Response\HtmlApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * An HTML page that shows an OpenAPI spec with a JavaScript viewer. The page holds only the address of
 * the spec and one script tag, the browser loads both, so the handler needs no other service.
 */
abstract class OpenApiUiHandler extends BaseHandler
{
    /**
     * @param string $specUrl address of the spec the browser loads, for example /api/v1/openapi (the endpoint of OpenApiHandler)
     * @param string|null $scriptUrl address of the viewer script, null is the pinned CDN build of the default version; set it to host the file yourself
     * @param string|null $scriptIntegrity the integrity attribute (sha384-...) of the script; null with the default script is its pinned hash and null with your own scriptUrl sends none
     */
    public function __construct(
        private readonly string $specUrl,
        private readonly string $title = 'API documentation',
        private readonly ?string $scriptUrl = null,
        private readonly ?string $scriptIntegrity = null,
    ) {
        parent::__construct();
    }

    /**
     * @return string address of the script, used when scriptUrl is null
     */
    abstract protected function defaultScriptUrl(): string;

    /**
     * @return string integrity attribute of defaultScriptUrl()
     */
    abstract protected function defaultScriptIntegrity(): string;

    /**
     * @param string $specUrl escaped for HTML
     * @param string $script the whole script tag
     */
    abstract protected function body(string $specUrl, string $script): string;

    public function getSpecUrl(): string
    {
        return $this->specUrl;
    }

    #[\Override]
    public function summary(): string
    {
        return 'API documentation';
    }

    /**
     * @return string[]
     */
    #[\Override]
    public function tags(): array
    {
        return ['openapi'];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new HtmlApiResponse(IResponse::S200_OK, $this->page());
    }

    /**
     * @return string the whole page, every setting is escaped for HTML
     */
    public function page(): string
    {
        $title = self::escape($this->title);

        return <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$title}</title>
            </head>
            <body>
            {$this->body(self::escape($this->specUrl), $this->scriptTag())}
            </body>
            </html>

            HTML;
    }

    /**
     * A viewer bundle that uses import.meta fails as a classic script with "Cannot use 'import.meta' outside a module".
     */
    protected function scriptIsModule(): bool
    {
        return false;
    }

    private function scriptTag(): string
    {
        $url = $this->scriptUrl ?? $this->defaultScriptUrl();
        $integrity = $this->scriptIntegrity ?? ($this->scriptUrl === null ? $this->defaultScriptIntegrity() : null);
        $attributes = ($this->scriptIsModule() ? 'type="module" ' : '') . sprintf('src="%s"', self::escape($url));
        if ($integrity !== null) {
            $attributes .= sprintf(' integrity="%s" crossorigin="anonymous"', self::escape($integrity));
        }

        return sprintf('<script %s></script>', $attributes);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
