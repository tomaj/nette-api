<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

/**
 * The request ID of the request ApiPresenter is running, for the code that has no request in its hands: the error handlers
 * and the log of the library. ApiPresenter sets it before the pipeline and clears it after, like RequestInput does with the body.
 *
 * @internal
 */
final class CurrentRequestId
{
    private static ?string $id = null;

    public static function set(?string $id): void
    {
        self::$id = $id;
    }

    public static function get(): ?string
    {
        return self::$id;
    }

    private function __construct()
    {
    }
}
