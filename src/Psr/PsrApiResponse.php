<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Psr\Http\Message\ResponseInterface as PsrResponse;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * A PSR-7 response made by a middleware, sent by Nette. The headers are already set by HttpBridge::toNette(),
 * the status code is set by the presenter like for every response, so only the body is left to send.
 */
final readonly class PsrApiResponse implements ResponseInterface
{
    public function __construct(private PsrResponse $response)
    {
    }

    public function getPsrResponse(): PsrResponse
    {
        return $this->response;
    }

    #[\Override]
    public function getCode(): int
    {
        return $this->response->getStatusCode();
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $body = $this->response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof()) {
            echo $body->read(8192);
        }
    }
}
