<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Security\SimpleIdentity;
use PHPUnit\Framework\TestCase;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\NoAuthorization;
use Tomaj\NetteApi\EndpointIdentifier;
use Tomaj\NetteApi\Error\DefaultErrorHandler;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Middleware\ApiRequestHandler;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Output\OutputInterface;
use Tomaj\NetteApi\Params\ParamsProcessor;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tomaj\NetteApi\Test\Error\LogDirectory;
use Tomaj\NetteApi\Test\Error\StaticConfigurator;
use Tomaj\NetteApi\Test\Security\Handlers\WhoAmIHandler;
use Tomaj\NetteApi\ValidationResult\ValidationResult;
use Tomaj\NetteApi\ValidationResult\ValidationResultInterface;

/**
 * 3.x checked the output of a handler against outputs() and the first output that matches was enough.
 */
final class ApiRequestHandlerTest extends TestCase
{
    use LogDirectory;

    public function testTheOutputsAfterTheFirstMatchAreNotAsked(): void
    {
        $asked = new \ArrayObject();
        $output = static fn (string $name, bool $ok): OutputInterface => new readonly class ($name, $ok, $asked) implements OutputInterface {
            /**
             * @param \ArrayObject<int, string> $asked
             */
            public function __construct(private string $name, private bool $ok, private \ArrayObject $asked)
            {
            }

            public function validate(ResponseInterface $response): ValidationResultInterface
            {
                $this->asked[] = $this->name;
                return new ValidationResult($this->ok ? ValidationResult::STATUS_OK : ValidationResult::STATUS_ERROR, ['no']);
            }
        };
        $outputs = [$output('no match', false), $output('match', true), $output('after the match', true)];
        $handler = new class ($outputs) extends BaseHandler {
            /**
             * @param list<OutputInterface> $outputs
             */
            public function __construct(private readonly array $outputs)
            {
                parent::__construct();
            }

            public function outputs(): array
            {
                return $this->outputs;
            }

            public function handle(array $params): ResponseInterface
            {
                return new JsonApiResponse(200, ['ok' => true]);
            }
        };
        $api = new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), $handler, new NoAuthorization());
        $request = Support::request()
            ->withAttribute(RequestAttributes::API, $api)
            ->withAttribute(RequestAttributes::PARAMS_INPUT, new ParamsProcessor([]));
        $configurator = new StaticConfigurator(true);

        $response = new ApiRequestHandler(new DefaultErrorHandler($configurator), $configurator)->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['no match', 'match'], $asked->getArrayCopy());
    }

    /**
     * Issue 208: a handler reads who called, for example to check who owns a record.
     */
    public function testTheHandlerGetsTheIdentityOfEachRequest(): void
    {
        $handler = new WhoAmIHandler();
        $api = new Api(new EndpointIdentifier('GET', 1, 'me'), $handler, new NoAuthorization());
        $request = Support::request()
            ->withAttribute(RequestAttributes::API, $api)
            ->withAttribute(RequestAttributes::PARAMS_INPUT, new ParamsProcessor([]));
        $configurator = new StaticConfigurator(true);
        $pipelineEnd = new ApiRequestHandler(new DefaultErrorHandler($configurator), $configurator);

        $emil = new SimpleIdentity(2, ['editor']);
        $response = $pipelineEnd->handle($request->withAttribute(RequestAttributes::SECURITY_IDENTITY, $emil));
        $this->assertSame(['id' => 2, 'roles' => ['editor']], json_decode((string) $response->getBody(), true));
        $this->assertSame($emil, $handler->getSecurityIdentity());

        $response = $pipelineEnd->handle($request);
        $this->assertSame(['id' => null, 'roles' => null], json_decode((string) $response->getBody(), true), 'the next request does not see the caller of the one before');

        $response = $pipelineEnd->handle($request->withAttribute(RequestAttributes::SECURITY_IDENTITY, 'emil'));
        $this->assertSame(['id' => null, 'roles' => null], json_decode((string) $response->getBody(), true), 'only a Nette Security identity is an identity');
    }

    /** the pipeline answers what a handler throws with the error handler, it does not reach the caller */
    public function testAnExceptionOfTheHandlerIsAnsweredAsAnError(): void
    {
        $handler = new class extends BaseHandler {
            public function handle(array $params): ResponseInterface
            {
                throw new \RuntimeException('database is gone');
            }
        };
        $api = new Api(new EndpointIdentifier('GET', 1, 'users', 'list'), $handler, new NoAuthorization());
        $request = Support::request()
            ->withAttribute(RequestAttributes::API, $api)
            ->withAttribute(RequestAttributes::PARAMS_INPUT, new ParamsProcessor([]));
        $configurator = new StaticConfigurator(false);

        $response = new ApiRequestHandler(new DefaultErrorHandler($configurator), $configurator)->handle($request);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('database is gone', $this->logged('exception'));
    }
}
