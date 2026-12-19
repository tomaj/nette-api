<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Observability;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tomaj\NetteApi\RateLimit\SystemClock;

/**
 * Picks the ID that follows a request through the log, the metrics, the traces and the error responses: a valid
 * X-Request-Id header of the client, else the trace id of a valid traceparent header (W3C Trace Context), else a new UUIDv7.
 * Anything else a client sends is dropped, so a header can never put a line break or a huge value into a log or a response.
 */
final readonly class RequestIdResolver
{
    public const string DEFAULT_HEADER = 'X-Request-Id';

    /** Letters, digits and . _ : = - are enough for the IDs of proxies and clouds, and none of them can break a log line or a header */
    private const string VALID_ID = '~^[A-Za-z0-9._:=-]{1,128}$~D';

    /** version-traceid-parentid-flags, as the W3C Trace Context says; the version ff is never valid */
    private const string TRACEPARENT = '~^(?!ff)[0-9a-f]{2}-(?!0{32})([0-9a-f]{32})-(?!0{16})[0-9a-f]{16}-[0-9a-f]{2}$~D';

    private ClockInterface $clock;

    /** @var \Closure(int<1, max>): string */
    private \Closure $random;

    /**
     * @param string $header the request header read and the response header sent
     * @param (\Closure(int<1, max>): string)|null $random the random bytes of a new UUID, for tests
     */
    public function __construct(
        private string $header = self::DEFAULT_HEADER,
        ?ClockInterface $clock = null,
        ?\Closure $random = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
        $this->random = $random ?? random_bytes(...);
    }

    public function header(): string
    {
        return $this->header;
    }

    public function resolve(ServerRequestInterface $request): string
    {
        // several headers of one name are joined with a comma, which is no valid ID
        $id = $request->getHeaderLine($this->header);
        if (preg_match(self::VALID_ID, $id) === 1) {
            return $id;
        }

        if (preg_match(self::TRACEPARENT, $request->getHeaderLine('traceparent'), $matches) === 1) {
            return $matches[1];
        }

        return $this->generate();
    }

    public function generate(): string
    {
        $now = $this->clock->now();
        $milliseconds = $now->getTimestamp() * 1000 + intdiv((int) $now->format('u'), 1000);
        // 48 bits of milliseconds, then 74 random bits between the version and the variant (RFC 9562, section 5.7)
        $bytes = substr(pack('J', $milliseconds), 2) . ($this->random)(10);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
}
