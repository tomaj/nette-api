<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Caching;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Dates of HTTP headers (RFC 9110, 5.6.7)
 *
 * @internal
 */
final class HttpDate
{
    private const array FORMATS = ['D, d M Y H:i:s \G\M\T', 'l, d-M-y H:i:s \G\M\T', 'D M j H:i:s Y'];

    public static function format(DateTimeInterface $date): string
    {
        return gmdate('D, d M Y H:i:s', $date->getTimestamp()) . ' GMT';
    }

    /** null for a text that is not an HTTP date, a header with it is ignored */
    public static function parse(string $value): ?DateTimeImmutable
    {
        // asctime pads a one-digit day with a second space
        $value = (string) preg_replace('~ +~', ' ', $value);
        foreach (self::FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
            if ($date !== false) {
                return $date;
            }
        }

        return null;
    }
}
