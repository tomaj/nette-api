<?php

declare(strict_types=1);

namespace App;

use Tomaj\NetteApi\Logger\ApiLoggerInterface;

/**
 * One JSON line per request. The request ID is the key that ties the line to the response header, the Problem Details
 * body, the metrics exemplar and the trace of the same request.
 */
final class FileApiLogger implements ApiLoggerInterface
{
    public function __construct(private string $file)
    {
    }

    public function log(
        int $responseCode,
        string $requestMethod,
        string $requestHeader,
        string $requestUri,
        string $requestIp,
        string $requestAgent,
        int $responseTime,
        string $requestId,
    ): bool {
        $line = json_encode([
            'request_id' => $requestId,
            'code' => $responseCode,
            'method' => $requestMethod,
            'uri' => $requestUri,
            'time_ms' => $responseTime,
        ], JSON_UNESCAPED_SLASHES);

        return file_put_contents($this->file, $line . "\n", FILE_APPEND | LOCK_EX) !== false;
    }
}
