<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Testing\Fixtures;

use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * Answers with the status, the headers and the body a test writes, whatever the content
 */
final class FixedResponseHandler extends BaseHandler implements ResponseInterface
{
    /**
     * @param array<string, list<string>> $headers
     * @param ?\Closure(IResponse): void $whenSent
     */
    public function __construct(
        private readonly int $code,
        private readonly string $body,
        private readonly array $headers = ['Content-Type' => ['application/json']],
        private readonly ?\Closure $whenSent = null,
        private readonly ?string $param = null,
    ) {
        parent::__construct();
    }

    #[\Override]
    public function params(): array
    {
        return $this->param === null ? [] : [new GetInputParam($this->param)->setRequired()];
    }

    #[\Override]
    public function outputs(): array
    {
        return new ArticleHandler()->outputs();
    }

    #[\Override]
    public function handle(array $params): ResponseInterface
    {
        return $this;
    }

    #[\Override]
    public function getCode(): int
    {
        return $this->code;
    }

    #[\Override]
    public function send(IRequest $httpRequest, IResponse $httpResponse): void
    {
        $httpResponse->setCode($this->code);
        foreach ($this->headers as $name => $values) {
            foreach ($values as $value) {
                $httpResponse->addHeader($name, $value);
            }
        }
        if ($this->whenSent !== null) {
            ($this->whenSent)($httpResponse);
        }
        echo $this->body;
    }
}
