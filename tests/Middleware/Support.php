<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Middleware;

use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Psr\HttpBridge;

/**
 * Builds PSR-7 requests with the bridge of the presenter and a handler that answers a fixed response
 */
final class Support
{
    /**
     * @param array<string, string> $headers
     */
    public static function request(array $headers = [], string $method = 'GET'): ServerRequestInterface
    {
        $bridge = new HttpBridge(new Request(new UrlScript('https://api.example.com/api/v1/users/list', '/'), [], [], [], $headers, $method));
        $server = ['REQUEST_URI' => '/api/v1/users/list'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        return $bridge->request($server)->withAttribute(HttpBridge::ATTRIBUTE, $bridge);
    }

    public static function handler(?ResponseInterface $response = null, ?\Throwable $throws = null): RequestHandlerInterface
    {
        return new class ($response ?? new Response(200, ['X-Own' => 'yes']), $throws) implements RequestHandlerInterface {
            public ?ServerRequestInterface $seen = null;

            public function __construct(private readonly ResponseInterface $response, private readonly ?\Throwable $throws)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen = $request;
                return $this->throws === null ? $this->response : throw $this->throws;
            }
        };
    }
}
