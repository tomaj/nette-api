<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Handler;

use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Handlers\RedocHandler;
use Tomaj\NetteApi\Handlers\ScalarHandler;
use Tomaj\NetteApi\Response\HtmlApiResponse;

/**
 * The Scalar and Redoc pages of issue #206: an HTML page that loads the spec, with assets that can be configured
 */
final class OpenApiUiHandlerTest extends TestCase
{
    public function testScalarPageWithTheDefaultCdnScript(): void
    {
        $page = new ScalarHandler('/api/v1/openapi', 'My API')->page();

        $this->assertSame(
            <<<'HTML'
                <!doctype html>
                <html lang="en">
                <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>My API</title>
                </head>
                <body>
                <script id="api-reference" data-url="/api/v1/openapi"></script>
                <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.88.1/dist/browser/standalone.js" integrity="sha384-/+P8jAh6vXrxoFm7hw4aezGHEyd1vRk5Q6zlQPwIkx+pM359uX7HyU9Js/ZnaqQb" crossorigin="anonymous"></script>
                </body>
                </html>

                HTML,
            $page,
        );
    }

    public function testRedocPageWithTheDefaultCdnScript(): void
    {
        $page = new RedocHandler('/api/v1/openapi')->page();

        $this->assertSame(
            <<<'HTML'
                <!doctype html>
                <html lang="en">
                <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>API documentation</title>
                </head>
                <body>
                <redoc spec-url="/api/v1/openapi"></redoc>
                <script type="module" src="https://cdn.jsdelivr.net/npm/redoc@3.4.1/bundles/redoc.standalone.js" integrity="sha384-HPATjpIiwv385zekFrf5Iz+s6tkk0zOmUjtM5CAV7L7Nsc+Y2lIcz8Yk2beZ+VJV" crossorigin="anonymous"></script>
                </body>
                </html>

                HTML,
            $page,
        );
    }

    public function testYourOwnScriptHasNoIntegrityUnlessYouGiveOne(): void
    {
        $page = new RedocHandler('/spec', 'T', '/assets/redoc.js')->page();

        $this->assertStringContainsString("<script type=\"module\" src=\"/assets/redoc.js\"></script>\n", $page);
        $this->assertStringNotContainsString('integrity', $page);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $page);
    }

    public function testYourOwnScriptWithItsIntegrity(): void
    {
        $page = new ScalarHandler('/spec', 'T', '/assets/scalar.js', 'sha384-abc')->page();

        $this->assertStringContainsString('<script src="/assets/scalar.js" integrity="sha384-abc" crossorigin="anonymous"></script>', $page);
    }

    public function testTheIntegrityOfTheDefaultScriptCanBeReplaced(): void
    {
        $page = new ScalarHandler('/spec', 'T', null, 'sha384-mine')->page();

        $this->assertStringContainsString('standalone.js" integrity="sha384-mine" crossorigin', $page);
    }

    public function testEverySettingIsEscaped(): void
    {
        $page = new ScalarHandler('/spec?a=1&b="2"', '<script>alert(1)</script>', '/x.js"><b>', 'x" onload="y')->page();

        $this->assertStringContainsString('<title>&lt;script&gt;alert(1)&lt;/script&gt;</title>', $page);
        $this->assertStringContainsString('data-url="/spec?a=1&amp;b=&quot;2&quot;"', $page);
        $this->assertStringContainsString('<script src="/x.js&quot;&gt;&lt;b&gt;" integrity="x&quot; onload=&quot;y" crossorigin="anonymous"></script>', $page);
        $this->assertStringNotContainsString('<b>', $page);
    }

    public function testHandlerReturnsThePageAsHtml(): void
    {
        $handler = new ScalarHandler('/api/v1/openapi', 'My API');

        $response = $handler->handle([]);

        $this->assertInstanceOf(HtmlApiResponse::class, $response);
        $this->assertSame(200, $response->getCode());
        $this->assertSame($handler->page(), $response->getHtml());
    }

    public function testDescriptionOfTheHandlers(): void
    {
        $scalar = new ScalarHandler('/spec');
        $redoc = new RedocHandler('/spec');

        $this->assertSame('API documentation', $scalar->summary());
        $this->assertSame('API documentation with Scalar', $scalar->description());
        $this->assertSame('API documentation with Redoc', $redoc->description());
        $this->assertSame(['openapi'], $redoc->tags());
        $this->assertSame([], $scalar->params());
    }

    public function testTheFractalManagerOfBaseHandlerIsInitialized(): void
    {
        $handler = new class('/api/v1/openapi') extends ScalarHandler {
            public function manager(): \League\Fractal\Manager
            {
                return $this->getFractal();
            }
        };

        $this->assertInstanceOf(\League\Fractal\Manager::class, $handler->manager());
    }
}
