<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tomaj\NetteApi\Misc\CorsOriginPolicy;
use Tomaj\NetteApi\Psr\Headers;
use Tomaj\NetteApi\Trace\RequestTrace;

/**
 * Adds the CORS headers to every response. ApiPresenter registers it first with the settings of api.cors,
 * setCorsHeader(), setCorsAllowedOrigins() and setCorsOriginValidator().
 */
final readonly class CorsMiddleware implements MiddlewareInterface
{
    public const string METHODS = 'POST, DELETE, PUT, PATCH, GET, OPTIONS';

    private const int HTTP_PORT = 80;

    /**
     * @param string $mode 'off', '*', 'reflect-unsafe', or one origin; see CorsMode
     * @param CorsOriginPolicy|null $policy when set, it decides instead of $mode
     */
    public function __construct(
        private string $mode = 'off',
        private ?CorsOriginPolicy $policy = null,
    ) {
    }

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $headers = $this->headers($request);
        RequestTrace::of($request)?->cors(
            $this->policy !== null ? $this->policy::class : $this->mode,
            self::single($request, 'Origin'),
            $headers,
        );
        return Headers::prepend($response, $headers);
    }

    /**
     * @return array<string, list<string>>
     */
    private function headers(ServerRequestInterface $request): array
    {
        $headers = ['Access-Control-Allow-Methods' => [self::METHODS]];

        if ($this->policy !== null) {
            foreach ($this->policy->headers(self::single($request, 'Origin')) as $name => $value) {
                $headers[$name][] = $value;
            }
            return $headers;
        }

        if ($this->mode === 'reflect-unsafe') {
            // the reflected value differs per request (it comes from the Referer), so shared caches must not reuse it for another site
            $headers['Vary'] = ['Origin, Referer'];
            $domain = self::refererOrigin(self::single($request, 'Referer'));
            if ($domain !== null) {
                $headers['Access-Control-Allow-Origin'] = [$domain];
                $headers['Access-Control-Allow-Credentials'] = ['true'];
            }
            return $headers;
        }

        if ($this->mode === '*') {
            $headers['Access-Control-Allow-Origin'] = ['*'];
        } elseif ($this->mode !== 'off') {
            $headers['Access-Control-Allow-Origin'] = [$this->mode];
        }
        return $headers;
    }

    private static function refererOrigin(?string $referer): ?string
    {
        if ($referer === null) {
            return null;
        }

        $parsed = parse_url($referer);
        if (!is_array($parsed) || !isset($parsed['scheme'], $parsed['host'])) {
            return null;
        }

        $url = $parsed['scheme'] . '://' . $parsed['host'];
        if (isset($parsed['port']) && $parsed['port'] !== self::HTTP_PORT) {
            $url .= ':' . $parsed['port'];
        }

        return $url;
    }

    /**
     * The value of a header the request has once and not empty; a repeated header is ambiguous, so it counts as missing
     */
    private static function single(ServerRequestInterface $request, string $name): ?string
    {
        $values = $request->getHeader($name);
        return count($values) === 1 && $values[0] !== '' ? $values[0] : null;
    }
}
