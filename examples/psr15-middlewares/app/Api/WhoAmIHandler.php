<?php

declare(strict_types=1);

namespace App\Api;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Handlers\PsrHandlerInterface;
use Tomaj\NetteApi\Middleware\RequestAttributes;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface as ApiResponse;

/**
 * Implements PsrHandlerInterface next to the usual handle(): the presenter calls handlePsr() with the PSR-7 request,
 * and the attributes the pipeline set, including the one that RequestIdMiddleware added.
 */
final class WhoAmIHandler extends BaseHandler implements PsrHandlerInterface
{
    public function handle(array $params): ApiResponse
    {
        return new JsonApiResponse(500, ['message' => 'handlePsr() answers']);
    }

    public function handlePsr(ServerRequestInterface $request): ResponseInterface
    {
        $endpoint = $request->getAttribute(RequestAttributes::ENDPOINT);
        $body = json_encode([
            'endpoint' => $endpoint instanceof \Tomaj\NetteApi\EndpointInterface ? rtrim($endpoint->getUrl(), '/') : null,
            'requestId' => $request->getAttribute('requestId'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return new Response(200, ['Content-Type' => 'application/json'], $body);
    }
}
