<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;

/**
 * 304 Not Modified, without a body. BaseHandler::notModified() returns it.
 */
final class NotModifiedResponse implements CacheableResponseInterface
{
    use SmartObject;
    use CacheableResponse;

    #[\Override]
    public function getCode(): int
    {
        return IResponse::S304_NotModified;
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $this->sendCachingHeaders($httpResponse);
    }
}
