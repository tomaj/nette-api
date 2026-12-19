<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Observability\Fixtures;

use OpenTelemetry\API\Trace\Span;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers with the span the code of an application would see as the current one
 */
final class SpanProbeHandler extends BaseHandler
{
    /**
     * @param array<string, mixed> $params
     */
    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return new JsonApiResponse(200, ['spanId' => Span::getCurrent()->getContext()->getSpanId()]);
    }
}
