<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Presenters;

use Nette\Application\Request;
use Nette\DI\Container;
use Nette\Http\Response as HttpResponse;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\ApiDecider;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\AlwaysOkHandler;
use Tomaj\NetteApi\Output\Configurator\DebuggerConfigurator;
use Tomaj\NetteApi\Params\PathInputParam;
use Tomaj\NetteApi\Params\PathValues;
use Tomaj\NetteApi\Presenters\ApiPresenter;

/**
 * The params() of a plain handler is read once per request, and its path params are checked against the URL there.
 */
final class ApiPresenterPathParamsTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        PathValues::reset();
    }

    public function testParamsOfAPlainHandlerAreReadOnceForARequest(): void
    {
        $handler = new class extends AlwaysOkHandler {
            public int $calls = 0;

            public function params(): array
            {
                $this->calls++;
                return parent::params();
            }
        };

        $response = $this->presenter($handler, 'list')->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users', 'apiAction' => 'list']));

        $this->assertSame(200, $response->getCode());
        $this->assertSame(1, $handler->calls);
    }

    public function testAPathParamOfAPlainHandlerNeedsItsSegmentInTheUrl(): void
    {
        $handler = new class extends AlwaysOkHandler {
            public function params(): array
            {
                return [new PathInputParam('id')];
            }
        };
        $presenter = $this->presenter($handler, 'detail');

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The URL has {} and the handler declares [id]');
        $presenter->run(new Request('Api:Api:default', 'GET', ['version' => '1', 'package' => 'users', 'apiAction' => 'detail']));
    }

    public function testThePreflightOfATemplatePathWithBracesInTheValueIsAnswered(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'OPTIONS';
        $handler = new class extends AlwaysOkHandler {
            public function params(): array
            {
                return [new PathInputParam('id')];
            }
        };
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', 1, 'users', '{id}/detail'), $handler, new NoAuthorization());
        $decider->enableGlobalPreflight();
        $presenter = new ApiPresenter();
        $presenter->apiDecider = $decider;
        $presenter->response = new HttpResponse();
        $presenter->context = new Container();
        $presenter->outputConfigurator = new DebuggerConfigurator();
        $presenter->errorHandler = new DefaultErrorHandler($presenter->outputConfigurator);

        $response = $presenter->run(new Request('Api:Api:default', 'OPTIONS', ['version' => '1', 'package' => 'users', 'apiAction' => '{x}', 'params' => 'detail']));

        $this->assertSame(200, $response->getCode());
    }

    private function presenter(AlwaysOkHandler $handler, string $action): ApiPresenter
    {
        $decider = new ApiDecider(new Container());
        $decider->addApi(new EndpointIdentifier('GET', 1, 'users', $action), $handler, new NoAuthorization());
        $presenter = new ApiPresenter();
        $presenter->apiDecider = $decider;
        $presenter->response = new HttpResponse();
        $presenter->context = new Container();
        $presenter->outputConfigurator = new DebuggerConfigurator();
        $presenter->errorHandler = new DefaultErrorHandler($presenter->outputConfigurator);

        return $presenter;
    }
}
