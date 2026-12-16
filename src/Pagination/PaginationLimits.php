<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Pagination;

use InvalidArgumentException;

/**
 * Reads and checks the limit of a request, shared by both kinds of pagination
 *
 * @internal
 */
final class PaginationLimits
{
    public static function check(int $defaultLimit, int $maxLimit): void
    {
        if ($defaultLimit < 1) {
            throw new InvalidArgumentException(sprintf('The default limit must be at least 1, got %d.', $defaultLimit));
        }
        if ($maxLimit < $defaultLimit) {
            throw new InvalidArgumentException(sprintf('The max limit %d cannot be lower than the default limit %d.', $maxLimit, $defaultLimit));
        }
    }

    /**
     * A whole number from 1 to $max, a string of digits from the query is accepted, null is $default
     *
     * @throws InvalidPaginationException
     */
    public static function integer(string $param, mixed $value, int $default, int $max): int
    {
        if ($value === null) {
            return $default;
        }
        if (is_string($value) && preg_match('~^[0-9]{1,18}$~D', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < 1) {
            throw new InvalidPaginationException($param, sprintf('%s must be a whole number from 1.', $param));
        }
        if ($value > $max) {
            throw new InvalidPaginationException($param, sprintf('%s must be at most %d.', $param, $max));
        }

        return $value;
    }
}
