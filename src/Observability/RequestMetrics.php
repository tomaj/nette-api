<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * What a MetricsCollectorInterface learns about one finished request
 */
final readonly class RequestMetrics
{
    /** The route of a request that matched no endpoint, so a scanner cannot make a label of every path it tries */
    public const string UNMATCHED = 'unmatched';

    /** The method of a request whose method is not one of KNOWN_METHODS, for the same reason */
    public const string OTHER_METHOD = '_OTHER';

    /** The methods of RFC 9110 and PATCH; the web server and X-HTTP-Method-Override let a client send any other word */
    private const array KNOWN_METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE', 'CONNECT'];

    /**
     * The method as a label or an attribute: the known ones as they are, every other word as OTHER_METHOD
     */
    public static function method(string $method): string
    {
        return in_array($method, self::KNOWN_METHODS, true) ? $method : self::OTHER_METHOD;
    }

    /**
     * @param string $route the URL template of the endpoint like "v1/users/{id}", never the path of the request; UNMATCHED for no endpoint
     * @param float $duration seconds from the start of ApiPresenter to the response
     * @param array<string, float> $steps seconds spent in each step of the pipeline (rate_limit, params, authorization, handler, ...), those that ran
     */
    public function __construct(
        public string $method,
        public string $route,
        public int $status,
        public float $duration,
        public string $requestId,
        public array $steps = [],
    ) {
    }
}
