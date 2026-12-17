<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Component;

use Latte\Engine;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Http\IRequest;
use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Authorization\ApiAuthorizationInterface;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\Component\ApiConsoleControl;
use Tomaj\NetteApi\Component\ApiConsoleFormFactoryInterface;
use Tomaj\NetteApi\Deprecation\Deprecation;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Handlers\EchoHandler;
use Tomaj\NetteApi\Link\ApiLink;

/**
 * The console gets the deprecation of the endpoint from the code that creates it (issue 203).
 */
final class ApiConsoleControlDeprecationTest extends TestCase
{
    private function render(?Deprecation $deprecation): string
    {
        $formFactory = new class implements ApiConsoleFormFactoryInterface {
            public function create(IRequest $request, EndpointInterface $endpoint, ApiHandlerInterface $handler, ApiAuthorizationInterface $authorization, ?ApiLink $apiLink = null): Form
            {
                return new Form();
            }
        };
        $control = new ApiConsoleControl(new Request(new UrlScript('http://localhost/')), new EndpointIdentifier('GET', '1', 'users'), new EchoHandler(), new NoAuthorization(), null, $formFactory, $deprecation);
        $control->setTemplateFilePath(__DIR__ . '/templates/deprecation.latte');

        $latteFactory = new class implements LatteFactory {
            public function create(?Control $control = null): Engine
            {
                return new Engine();
            }
        };
        $presenter = new class extends Presenter {
        };
        $presenter->injectPrimary(new Request(new UrlScript('http://localhost/')), new Response(), null, null, null, null, new TemplateFactory($latteFactory));
        $presenter->addComponent($control, 'console');

        ob_start();
        $control->render();
        return trim((string) ob_get_clean());
    }

    public function testTheTemplateGetsTheDeprecation(): void
    {
        $this->assertSame('Deprecated since 2026-11-01. Stops working on 2027-06-30.', $this->render(new Deprecation('2026-11-01', '2027-06-30')));
    }

    public function testWithoutOneTheTemplateGetsNull(): void
    {
        $this->assertSame('none', $this->render(null));
    }
}
