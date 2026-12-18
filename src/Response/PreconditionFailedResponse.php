<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Response;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\SmartObject;

/**
 * What BaseHandler::preconditionFailed() returns. ApiPresenter answers it with the 412 of the error handler,
 * in the error format of the API.
 */
final class PreconditionFailedResponse implements ResponseInterface
{
    use SmartObject;

    #[\Override]
    public function getCode(): int
    {
        return IResponse::S412_PreconditionFailed;
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
    }
}
