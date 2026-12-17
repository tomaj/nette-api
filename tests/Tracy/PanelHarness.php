<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Tracy;

use Nette\Http\FileUpload;
use DOMDocument;
use DOMElement;
use Nette\Application\IResponse;
use Nette\Application\Request;
use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Http\Request as HttpRequest;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Presenters\ApiPresenter;
use Tomaj\NetteApi\RateLimit\RateLimiterInterface;
use Tomaj\NetteApi\Tracy\ApiPanel;
use Tracy\Debugger;

/**
 * Runs requests through a real ApiPresenter with the panel of issue 207 and reads the panel as its rows.
 * A test that uses it runs in its own process, as every test of the suite does, so enabling Tracy stays in it.
 */
trait PanelHarness
{
    private ApiDecider $decider;

    private ApiPanel $panel;

    private string $logDirectory;

    protected function setUp(): void
    {
        $this->logDirectory = sys_get_temp_dir() . '/nette-api-panel-' . bin2hex(random_bytes(4));
        mkdir($this->logDirectory);
        $this->decider = new ApiDecider(new Container());
        $this->panel = new ApiPanel();
        $_GET = $_POST = $_FILES = [];
        unset($_SERVER['REQUEST_URI']);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->logDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->logDirectory);
    }

    private function enableTracy(bool $mode = Debugger::Development): void
    {
        Debugger::enable($mode, $this->logDirectory);
        // PHPUnit reports a test that leaves handlers behind
        restore_error_handler();
        restore_exception_handler();
    }

    private function endpoint(string $method, string $package, ApiHandlerInterface $handler, ?ApiAuthorizationInterface $authorization = null, ?RateLimiterInterface $rateLimit = null): void
    {
        $this->decider->addApi(new EndpointIdentifier($method, '1', $package), $handler, $authorization ?? new NoAuthorization(), $rateLimit);
    }

    private function presenter(?IRequest $httpRequest = null): ApiPresenter
    {
        $httpRequest ??= new HttpRequest(new UrlScript('http://localhost/api'));
        $presenter = new ApiPresenter();
        $presenter->apiDecider = $this->decider;
        $presenter->response = new HttpResponse();
        $presenter->context = new class ($httpRequest) extends Container {
            public function __construct(private readonly IRequest $httpRequest)
            {
                parent::__construct();
            }

            public function getByType(string $type, bool $throw = true): ?object
            {
                return $type === IRequest::class ? $this->httpRequest : null;
            }

            public function findByType(string $type): array
            {
                return [];
            }
        };
        $presenter->outputConfigurator = new DebuggerConfigurator();
        $presenter->errorHandler = new DefaultErrorHandler($presenter->outputConfigurator);
        $presenter->setDebugPanel($this->panel);

        return $presenter;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, FileUpload> $files
     */
    private function httpRequest(string $method, string $uri, array $headers = [], array $query = [], array $post = [], string $body = '', array $files = []): IRequest
    {
        $_GET = $query;
        $_POST = $post;
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['REQUEST_METHOD'] = $method;
        $url = new UrlScript('http://localhost' . $uri);

        return new HttpRequest($url->withQuery($query), $post, $files, headers: $headers, method: $method, rawBodyCallback: static fn (): string => $body);
    }

    private function send(string $method, string $package, ?IRequest $httpRequest = null): IResponse
    {
        $httpRequest ??= $this->httpRequest($method, '/api/v1/' . $package);

        return $this->presenter($httpRequest)->run(new Request('Api:Api:default', $method, ['version' => '1', 'package' => $package]));
    }

    /**
     * @return array<string, array<string, string>> section => row name => value, repeated names joined with " | "
     */
    private function sections(?string $html = null): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8">' . ($html ?? $this->panel->getPanel()), LIBXML_NOERROR);
        $sections = [];
        foreach ($document->getElementsByTagName('h2') as $title) {
            $rows = [];
            $next = $title->nextElementSibling;
            if ($next instanceof DOMElement && $next->tagName === 'table') {
                foreach ($next->getElementsByTagName('tr') as $row) {
                    $name = trim((string) $row->getElementsByTagName('th')->item(0)?->textContent);
                    $value = (string) $row->getElementsByTagName('td')->item(0)?->textContent;
                    $rows[$name] = isset($rows[$name]) ? $rows[$name] . ' | ' . $value : $value;
                }
            }
            $sections[$title->textContent] = $rows;
        }

        return $sections;
    }

    private function tab(): string
    {
        return trim(html_entity_decode(strip_tags($this->panel->getTab()), ENT_QUOTES | ENT_HTML5));
    }
}
