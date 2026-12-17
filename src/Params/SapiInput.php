<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Params;

/**
 * filter_input() reads what the web server received, not the superglobals, so on the command line it sees nothing and
 * GetInputParam, PostInputParam and CookieInputParam fall back to the raw value. The tester needs them to read a request
 * the way a web server makes them read it, with the types converted and the shape checked, so it turns the emulation on.
 *
 * @internal
 */
final class SapiInput
{
    private static bool $emulated = false;

    /**
     * @return bool the previous value, for the caller to set back
     */
    public static function emulate(bool $emulated): bool
    {
        $previous = self::$emulated;
        self::$emulated = $emulated;
        return $previous;
    }

    public static function emulated(): bool
    {
        return self::$emulated;
    }

    /**
     * What filter_input() returns for a request with these variables: null without the variable,
     * false for a list where one value is asked and the other way round
     *
     * @param array<array-key, mixed> $variables
     */
    public static function read(array $variables, string $key, bool $multi): mixed
    {
        if (!isset($variables[$key])) {
            return null;
        }

        return is_array($variables[$key]) === $multi ? $variables[$key] : false;
    }
}
