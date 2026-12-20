<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Nette\Security\IIdentity;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Observability\Observation;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Caching\Preconditions;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;
use Tomaj\NetteApi\Input\UnsupportedMediaTypeException;
use Tomaj\NetteApi\Output\Configurator\ConfiguratorInterface;
use Tomaj\NetteApi\Pagination\InvalidPaginationException;
use Tomaj\NetteApi\Params\ParamsProcessor;
use Tomaj\NetteApi\Psr\HttpBridge;
use Tomaj\NetteApi\Response\NotModifiedResponse;
use Tomaj\NetteApi\Response\PreconditionFailedResponse;

/**
 * The end of the pipeline: answers a params error that is not invalid input (415, 500), calls the handler of the endpoint and checks its output against outputs().
 * The params, the authorization and the answer to invalid input (400) are already done by the stages before it.
 *
 * @internal
 */
final readonly class ApiRequestHandler implements RequestHandlerInterface
{
    public function __construct(
        private ErrorHandlerInterface $errorHandler,
        private ConfiguratorInterface $outputConfigurator,
    ) {
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        $input = $request->getAttribute(RequestAttributes::PARAMS_INPUT);
        if (!$api instanceof Api || !($input instanceof ParamsProcessor || $input instanceof Throwable)) {
            throw new \LogicException('ApiRequestHandler needs the "' . RequestAttributes::API . '" and the params that ApiPresenter reads before it.');
        }
        $params = $request->getAttribute(RequestAttributes::PARAMS);
        $params = is_array($params) ? $params : [];
        $bridge = HttpBridge::of($request);

        if ($input instanceof Throwable) {
            if (!$input instanceof UnsupportedMediaTypeException) {
                Observation::of($request)?->failed($input);
            }
            return $bridge->response($input instanceof UnsupportedMediaTypeException
                ? $this->errorHandler->handleUnsupportedMediaType($input->getMessage())
                : $this->errorHandler->handle($input, $params));
        }

        $handler = $api->getHandler();
        if ($handler instanceof BaseHandler) {
            $identity = $request->getAttribute(RequestAttributes::SECURITY_IDENTITY);
            $handler->setSecurityIdentity($identity instanceof IIdentity ? $identity : null);
            $handler->setPreconditions(Preconditions::of($request));
        }

        $trace = RequestTrace::of($request);
        $observation = Observation::of($request);
        $trace?->start('handler');
        $observation?->startStep('handler');
        try {
            try {
                if ($handler instanceof PsrHandlerInterface) {
                    return $handler->handlePsr($request);
                }

                $response = $handler instanceof DefaultHandler
                    ? $this->errorHandler->handleNotFound($api->getEndpoint())
                    : $handler->handle($params);
            } finally {
                $trace?->stop('handler');
                $observation?->endStep('handler');
            }
            $trace?->start('output');
            $observation?->startStep('output');

            // the answers of notModified() and preconditionFailed() are not outputs of the handler
            if ($response instanceof PreconditionFailedResponse) {
                return $bridge->response($this->errorHandler->handlePreconditionFailed());
            }
            if ($response instanceof NotModifiedResponse) {
                return $bridge->response($response);
            }

            if ($this->outputConfigurator->validateSchema()) {
                $outputs = $handler->outputs();
                $outputValid = $outputs === []; // back compatibility for handlers with no outputs defined
                $outputValidatorErrors = [];
                foreach ($outputs as $output) {
                    $validationResult = $output->validate($response);
                    if ($validationResult->isOk()) {
                        $outputValid = true;
                        break;
                    }

                    $outputValidatorErrors[] = $validationResult->getErrors();
                }

                if (!$outputValid) {
                    $response = $this->errorHandler->handleSchema($outputValidatorErrors, $params);
                }
            }

            return $bridge->response($response);
        } catch (InvalidPaginationException $exception) {
            $trace?->params($params, [$exception->getParam() => [$exception->getMessage()]]);
            // a page, a limit or a cursor of the request that fromParams() refused is a mistake of the client
            return $bridge->response($this->errorHandler->handleInputParams([$exception->getParam() => [$exception->getMessage()]]));
        } catch (Throwable $throwable) {
            $trace?->failed($throwable);
            $observation?->failed($throwable);
            return $bridge->response($this->errorHandler->handle($throwable, $params));
        } finally {
            $trace?->stop('output');
            $observation?->endStep('output');
        }
    }
}
