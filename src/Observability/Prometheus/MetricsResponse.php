<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability\Prometheus;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Prometheus\RenderTextFormat;
use Tomaj\NetteApi\Response\TextApiResponse;

/**
 * The metrics in the Prometheus text format, with the media type a scraper expects
 */
final class MetricsResponse extends TextApiResponse
{
    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $httpResponse->setContentType($this->getContentType());
        parent::send($httpRequest, $httpResponse);
    }

    public function getContentType(): string
    {
        return RenderTextFormat::MIME_TYPE;
    }
}
