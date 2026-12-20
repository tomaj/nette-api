<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Logger;

interface ApiLoggerInterface
{
    /**
     * @param string $requestId the ID of the request, also sent in the response header; the same one is in the Problem Details
     *                          and the Tracy log of the request and in its metrics and traces
     */
    public function log(
        int $responseCode,
        string $requestMethod,
        string $requestHeader,
        string $requestUri,
        string $requestIp,
        string $requestAgent,
        int $responseTime,
        string $requestId,
    ): bool;
}
