<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use InvalidArgumentException;

/**
 * A pagination value of the request is out of bounds or not a valid cursor. ApiPresenter answers it with 400
 * for the parameter named in $param.
 */
final class InvalidPaginationException extends InvalidArgumentException
{
    public function __construct(private readonly string $param, string $message)
    {
        parent::__construct($message);
    }

    public function getParam(): string
    {
        return $this->param;
    }
}
