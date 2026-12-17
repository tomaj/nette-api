<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Component;

use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Bridges\ApplicationLatte\UIExtension;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * The dates of a deprecated endpoint (issue 203) in the console and in the listing, rendered from the templates of the library.
 */
final class DeprecationTemplatesTest extends TestCase
{
    private function handler(bool $deprecated = false, string $description = ''): BaseHandler
    {
        return new class ($deprecated, $description) extends BaseHandler {
            public function __construct(private readonly bool $deprecatedFlag, private readonly string $text)
            {
                parent::__construct();
            }

            public function deprecated(): bool
            {
                return $this->deprecatedFlag;
            }

            public function description(): string
            {
                return $this->text;
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, []);
            }
        };
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function render(string $template, array $parameters): string
    {
        $latte = new Engine();
        $latte->setLoader(new StringLoader());
        $latte->addExtension(new UIExtension(null));
        $latte->addProvider('uiControl', new class {
            public function link(string $destination, mixed ...$args): string
            {
                return '/select';
            }

            public function getComponent(string $name): object
            {
                return new class {
                    public function render(): void
                    {
                        echo '<form></form>';
                    }
                };
            }
        });
        return $latte->renderToString((string) file_get_contents(__DIR__ . '/../../src/Component/' . $template), $parameters);
    }

    private function deprecation(): Deprecation
    {
        return new Deprecation('2026-11-01', '2027-06-30', 'https://api.example.com/docs/migrate-v2', 'GET /v2/users');
    }

    public function testTheConsoleShowsTheDates(): void
    {
        $html = $this->render('console.latte', ['handler' => $this->handler(), 'deprecation' => $this->deprecation()]);

        $this->assertStringContainsString('<span class="btn btn-sm btn-danger">API is deprecated</span>', $html);
        $this->assertStringContainsString('<p class="deprecation">Deprecated since 2026-11-01. Stops working on 2027-06-30. Use GET /v2/users instead. Migration guide: https://api.example.com/docs/migrate-v2</p>', $html);
    }

    public function testTheConsoleKeepsTheMarkOfAHandlerThatIsOnlyDeprecated(): void
    {
        $html = $this->render('console.latte', ['handler' => $this->handler(true), 'deprecation' => null]);

        $this->assertStringContainsString('API is deprecated', $html);
        $this->assertStringNotContainsString('class="deprecation"', $html);
    }

    public function testTheConsoleShowsNothingForAnEndpointThatIsNotDeprecated(): void
    {
        $html = $this->render('console.latte', ['handler' => $this->handler(), 'deprecation' => null]);

        $this->assertStringNotContainsString('deprecated', $html);
        $this->assertStringNotContainsString('class="deprecation"', $html);
    }

    public function testTheListingStrikesThroughAndDatesADeprecatedEndpoint(): void
    {
        $apis = ['1' => [
            new Api(new EndpointIdentifier('GET', '1', 'users'), $this->handler(), new NoAuthorization(), null, [], $this->deprecation()),
            new Api(new EndpointIdentifier('GET', '1', 'orders'), $this->handler(true), new NoAuthorization()),
            new Api(new EndpointIdentifier('GET', '1', 'ping'), $this->handler(), new NoAuthorization()),
        ]];

        $html = $this->render('api_listing.latte', ['apis' => $apis]);

        $this->assertSame(2, substr_count($html, '<s title="Deprecated">'), 'the attribute and deprecated() both strike the url through');
        $this->assertSame(1, substr_count($html, 'class="text-muted small"'));
        $this->assertStringContainsString('<div class="text-muted small">Deprecated since <span class="text-nowrap">2026-11-01</span>. Stops working on <span class="text-nowrap">2027-06-30</span>. Use GET /v2/users instead. Migration guide: https://api.example.com/docs/migrate-v2</div>', $html, 'a date never breaks across two lines');
    }
}
