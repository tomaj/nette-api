<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Caching;

use InvalidArgumentException;

/**
 * Entity tags as they are written in the ETag header: "v42" (strong) or W/"v42" (weak)
 *
 * @internal
 */
final class ETag
{
    /**
     * @throws InvalidArgumentException for a value a header cannot hold between quotes
     */
    public static function of(string $value, bool $weak = false): string
    {
        if (preg_match('~^[\x21\x23-\x7E\x80-\xFF]*$~D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf(
                "'%s' cannot be an ETag: it has a space, a quote or a control character. Pass the value without quotes, for example 'v42' or a hash.",
                addcslashes($value, "\0..\37\177"),
            ));
        }

        return ($weak ? 'W/' : '') . '"' . $value . '"';
    }

    /** the same body always gets the same tag */
    public static function ofBody(string $body, bool $weak = false): string
    {
        return self::of(hash('sha256', $body), $weak);
    }

    /**
     * Whether a tag is in the value of If-Match or If-None-Match. The strong comparison of RFC 9110, which If-Match uses,
     * never matches a weak tag; the weak one ignores W/.
     */
    public static function isListed(string $etag, string $header, bool $strong): bool
    {
        preg_match_all('~(W/)?"[^"]*"~', $header, $matches);
        return array_any($matches[0], fn(string $listed): bool => $strong ? $listed === $etag && !str_starts_with($etag, 'W/') : self::opaque($listed) === self::opaque($etag));
    }

    private static function opaque(string $etag): string
    {
        return str_starts_with($etag, 'W/') ? substr($etag, 2) : $etag;
    }
}
