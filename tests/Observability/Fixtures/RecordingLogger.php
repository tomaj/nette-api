<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use Tomaj\NetteApi\Logger\ApiLoggerInterface;

final class RecordingLogger implements ApiLoggerInterface
{
    /** @var list<array{code: int, requestId: string}> */
    public array $calls = [];

    #[\Override]
    public function log(int $responseCode, string $requestMethod, string $requestHeader, string $requestUri, string $requestIp, string $requestAgent, int $responseTime, string $requestId): bool
    {
        $this->calls[] = ['code' => $responseCode, 'requestId' => $requestId];
        return true;
    }
}
