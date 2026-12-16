<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Keeps the X-Request-Id of the client, or makes one, hands it to the handler as the "requestId" attribute
 * and sends it back, so a client and the server log can name the same request.
 */
final class RequestIdMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = $request->getHeaderLine('X-Request-Id');
        if (preg_match('~^[A-Za-z0-9._-]{1,64}$~', $id) !== 1) {
            $id = bin2hex(random_bytes(8));
        }

        return $handler->handle($request->withAttribute('requestId', $id))->withHeader('X-Request-Id', $id);
    }
}
