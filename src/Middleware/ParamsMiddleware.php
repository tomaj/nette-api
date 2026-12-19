<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Trace\RequestTrace;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Handlers\ApiHandlerInterface;
use Tomaj\NetteApi\Handlers\CorsPreflightHandlerInterface;
use Tomaj\NetteApi\Handlers\DefaultHandler;
use Tomaj\NetteApi\Handlers\TypedHandler;
use Tomaj\NetteApi\Input\EndpointTemplate;
use Tomaj\NetteApi\Params\InputParam;
use Tomaj\NetteApi\Params\ParamInterface;
use Tomaj\NetteApi\Params\ParamsProcessor;

/**
 * Reads the params of the handler and keeps the result for the later stages. It answers nothing: the authorization comes
 * first, so a client without access learns nothing about the endpoint. A body in a media type the typed handler does not
 * accept (415), an exception while the params are read (for example from the constructor of a nested DTO or a caster)
 * are answered by ApiRequestHandler; invalid values (400) by InputErrorMiddleware.
 *
 * @internal
 */
final readonly class ParamsMiddleware implements MiddlewareInterface
{
    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        if (!$api instanceof Api) {
            throw new \LogicException('ParamsMiddleware runs after the endpoint lookup of ApiPresenter, the request has no "' . RequestAttributes::API . '" attribute.');
        }

        $apiHandler = $api->getHandler();
        $params = [];
        $handlerParams = null;
        $trace = RequestTrace::of($request);
        $trace?->start('params');
        try {
            $handlerParams = $apiHandler->params();
            $processor = new ParamsProcessor($handlerParams);
            $params = $processor->isError() ? [] : $processor->getValues();
            $trace?->params($params, $processor->getErrors());
        } catch (Throwable $throwable) {
            $processor = $throwable;
            $trace?->failed($throwable);
        }
        $trace?->stop('params');
        if ($handlerParams !== null && !$apiHandler instanceof TypedHandler && !$apiHandler instanceof DefaultHandler && !$apiHandler instanceof CorsPreflightHandlerInterface) {
            // a configuration error of the project, thrown and not answered; a typed handler is checked in ApiDecider.
            // The DefaultHandler of an unknown endpoint and the global preflight handler belong to an endpoint with the URL
            // of the request, which may hold any braces
            $this->assertPathParams($api, $apiHandler, $handlerParams);
        }

        return $handler->handle($request
            ->withAttribute(RequestAttributes::PARAMS, $params)
            ->withAttribute(RequestAttributes::PARAMS_INPUT, $processor));
    }

    /**
     * A URL template must match the path params of a plain handler, and a path param needs a {name} in the URL.
     *
     * @param array<ParamInterface> $params the params read from the handler
     */
    private function assertPathParams(Api $api, ApiHandlerInterface $handler, array $params): void
    {
        $names = [];
        foreach ($params as $param) {
            if ($param->getType() === InputParam::TYPE_PATH) {
                $names[] = $param->getKey();
            }
        }

        EndpointTemplate::assert($api->getEndpoint()->getUrl(), $names, $handler::class);
    }
}
