<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Response\JsonApiResponse;
use Tomaj\NetteApi\Response\ResponseInterface;
use Tracy\Debugger;
use Tracy\ILogger;

/** Remembers where Tracy would log while the request runs */
final class LoggerSpyHandler extends BaseHandler
{
    public ?ILogger $logger = null;

    public ?string $logDirectory = null;

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        $this->logger = Debugger::getLogger();
        $this->logDirectory = Debugger::$logDirectory;
        return new JsonApiResponse(200, []);
    }
}
