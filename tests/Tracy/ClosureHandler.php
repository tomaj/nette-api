<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Tracy;

use Tomaj\NetteApi\Handlers\BaseHandler;
use Tomaj\NetteApi\Params\GetInputParam;
use Tomaj\NetteApi\Params\ParamInterface;
use Tomaj\NetteApi\Response\ResponseInterface;

/**
 * A handler whose params and answer a test gives
 */
final class ClosureHandler extends BaseHandler
{
    /**
     * @param \Closure(array<mixed>): ResponseInterface $handle
     * @param list<ParamInterface> $inputs
     */
    public function __construct(private readonly \Closure $handle, private readonly array $inputs = [])
    {
        parent::__construct();
    }

    public function params(): array
    {
        return $this->inputs;
    }

    public function handle(array $params): ResponseInterface
    {
        return ($this->handle)($params);
    }

    public static function role(): GetInputParam
    {
        return (new GetInputParam('role'))->setRequired()->setAvailableValues(['admin', 'editor']);
    }
}
