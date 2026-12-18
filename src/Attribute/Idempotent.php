<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Attribute;

/**
 * A repeated request with the same Idempotency-Key header gets the response of the first one, for all endpoints of the handler class.
 * Without it, api.defaults.idempotency applies.
 *
 *     #[Idempotent]                                    the response is kept for api.idempotency.ttl, the header is optional
 *     #[Idempotent(ttl: '1 hour', required: true)]     kept for one hour, a request without the header is answered with 400
 *     #[Idempotent(false)]                             the header is ignored, also when api.defaults.idempotency is on
 *
 * ttl is a number of seconds or a text like '30 minutes', '24 hours', '7 days'. An option left out comes from api.idempotency.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Idempotent
{
    /** @var array{ttl: int|string|null, required: bool|null}|false */
    public array|false $idempotency;

    public function __construct(bool $enabled = true, int|string|null $ttl = null, ?bool $required = null)
    {
        if (!$enabled && ($ttl !== null || $required !== null)) {
            throw new \InvalidArgumentException("#[Idempotent(false)] turns the idempotency off, so its ttl and required would be ignored. Use either #[Idempotent(false)] or #[Idempotent(ttl: '1 hour', required: true)].");
        }
        $this->idempotency = $enabled ? ['ttl' => $ttl, 'required' => $required] : false;
    }
}
