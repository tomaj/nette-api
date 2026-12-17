<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Error;

use Tomaj\NetteApi\EndpointInterface;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * An ErrorHandlerInterface that words the 410 answer for an endpoint after its sunset date. The built-in handlers implement it;
 * without it the answer is a JSON error like the one of DefaultErrorHandler.
 */
interface GoneErrorHandlerInterface
{
    /**
     * The endpoint is past its sunset date and api.deprecation.gone is on (410)
     */
    public function handleGone(EndpointInterface $endpoint): ResponseInterface;
}
