<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;

/**
 * An HTML page as the response of an endpoint, for example the API documentation of ScalarHandler
 */
class HtmlApiResponse implements CacheableResponseInterface
{
    use SmartObject;
    use CacheableResponse;

    public function __construct(private readonly int $code, private readonly string $html)
    {
    }

    #[\Override]
    public function getCode(): int
    {
        return $this->code;
    }

    public function getHtml(): string
    {
        return $this->html;
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $httpResponse->setContentType('text/html', 'utf-8');
        $this->sendCachingHeaders($httpResponse, $this->html);
        $httpResponse->setHeader('Content-Length', (string) strlen($this->html));
        echo $this->html;
    }
}
