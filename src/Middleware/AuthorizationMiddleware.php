<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use Tomaj\NetteApi\Api;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Asks the authorization of the endpoint and gives the answer of the error handler when it refuses (401 or 403 by default), or 500 when the authorization throws. It adds the identity to the request.
 *
 * @internal
 */
final readonly class AuthorizationMiddleware implements MiddlewareInterface
{
    public function __construct(private ErrorHandlerInterface $errorHandler)
    {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $api = $request->getAttribute(RequestAttributes::API);
        if (!$api instanceof Api) {
            throw new \LogicException('AuthorizationMiddleware runs after the endpoint lookup of ApiPresenter, the request has no "' . RequestAttributes::API . '" attribute.');
        }
        $params = $request->getAttribute(RequestAttributes::PARAMS);
        $params = is_array($params) ? $params : [];
        $bridge = HttpBridge::of($request);
        $authorization = $api->getAuthorization();

        try {
            if (!$authorization->authorized()) {
                return $bridge->response($this->errorHandler->handleAuthorization($authorization, $params));
            }
        } catch (Throwable $throwable) {
            return $bridge->response($this->errorHandler->handleAuthorizationException($throwable, $params));
        }

        try {
            $identity = $authorization instanceof AuthorizationIdentityInterface ? $authorization->getIdentity() : null;
        } catch (Throwable $throwable) {
            return $bridge->response($this->errorHandler->handleAuthorizationException($throwable, $params));
        }

        return $handler->handle($request->withAttribute(RequestAttributes::IDENTITY, $identity));
    }
}
