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
use Tomaj\NetteApi\Attribute\Authorize;
use Tomaj\NetteApi\Authorization\AclAuthorization;
use Tomaj\NetteApi\Authorization\AuthorizationForbiddenInterface;
use Tomaj\NetteApi\Authorization\AuthorizationIdentityInterface;
use Tomaj\NetteApi\Authorization\IdentityAuthorizationInterface;
use Tomaj\NetteApi\Error\ErrorHandlerInterface;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Asks the authorization of the endpoint and answers 401 when it refuses, 403 when it refuses a caller it knows (AuthorizationForbiddenInterface)
 * and 500 when the authorization throws. It adds the identity string and the Nette Security identity to the request.
 *
 * A handler with #[Authorize] whose endpoint has no AclAuthorization answers 500: the rules of an endpoint registered
 * by hand are not read by anybody, and an endpoint that looks protected must not be open.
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

        $trace = RequestTrace::of($request);
        $trace?->start('authorization');
        try {
            if (!$authorization instanceof AclAuthorization && Authorize::ofClass($api->getHandler()::class) !== []) {
                throw new \LogicException(sprintf(
                    'Handler %s has #[Authorize], but the authorization of its endpoint (%s) does not check the rules. The api extension adds them to the endpoints it registers; for an endpoint added by hand with ApiDecider::addApi() wrap the authorization in %s.',
                    $api->getHandler()::class,
                    $authorization::class,
                    AclAuthorization::class,
                ));
            }
            if (!$authorization->authorized()) {
                $trace?->authorization($authorization, false, $authorization->getErrorMessage());
                $trace?->stop('authorization');
                return $bridge->response($authorization instanceof AuthorizationForbiddenInterface && $authorization->isForbidden()
                    ? $this->errorHandler->handleForbidden($authorization, $params)
                    : $this->errorHandler->handleAuthorization($authorization, $params));
            }
        } catch (Throwable $throwable) {
            $trace?->failed($throwable);
            $trace?->stop('authorization');
            return $bridge->response($this->errorHandler->handleAuthorizationException($throwable, $params));
        }

        try {
            $identity = $authorization instanceof AuthorizationIdentityInterface ? $authorization->getIdentity() : null;
            $securityIdentity = $authorization instanceof IdentityAuthorizationInterface ? $authorization->getSecurityIdentity() : null;
        } catch (Throwable $throwable) {
            $trace?->failed($throwable);
            $trace?->stop('authorization');
            return $bridge->response($this->errorHandler->handleAuthorizationException($throwable, $params));
        }
        $trace?->authorization($authorization, true, identity: $identity);
        $trace?->stop('authorization');

        return $handler->handle($request
            ->withAttribute(RequestAttributes::IDENTITY, $identity)
            ->withAttribute(RequestAttributes::SECURITY_IDENTITY, $securityIdentity));
    }
}
