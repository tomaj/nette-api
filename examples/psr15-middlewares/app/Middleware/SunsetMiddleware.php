<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Tells the clients of an old API version when it goes away (the Sunset header, RFC 8594).
 */
final readonly class SunsetMiddleware implements MiddlewareInterface
{
    public function __construct(private string $date)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('Sunset', $this->date);
    }
}
