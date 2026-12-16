<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Nette\Http\IResponse;

/**
 * An HTTP response that only remembers what a response of this library sends, so HttpBridge can turn it into a PSR-7 response.
 * Nette\Http\Response is final and calls header(), which cannot be undone, so it cannot record.
 * HttpBridge::toNette() takes it in place of the Nette response, which lets a test read what was sent and removed.
 *
 * @internal
 */
final class RecordingHttpResponse implements IResponse
{
    private const string CACHE_OFF = 's-maxage=0, max-age=0, must-revalidate';

    private const string LONG_AGO = 'Mon, 23 Jan 1978 10:00:00 GMT';

    private int $code = self::S200_OK;

    /** @var array<string, array{name: string, values: list<string>}> keyed by the lower-case name */
    private array $headers = [];

    #[\Override]
    public function setCode(int $code, ?string $reason = null): static
    {
        $this->code = $code;
        return $this;
    }

    #[\Override]
    public function getCode(): int
    {
        return $this->code;
    }

    #[\Override]
    public function setHeader(string $name, ?string $value): static
    {
        unset($this->headers[strtolower($name)]);
        if ($value !== null) {
            $this->addHeader($name, $value);
        }
        return $this;
    }

    public function deleteHeader(string $name): static
    {
        unset($this->headers[strtolower($name)]);
        return $this;
    }

    #[\Override]
    public function addHeader(string $name, string $value): static
    {
        $key = strtolower($name);
        $this->headers[$key] ??= ['name' => $name, 'values' => []];
        $this->headers[$key]['values'][] = $value;
        return $this;
    }

    #[\Override]
    public function setContentType(string $type, ?string $charset = null): static
    {
        return $this->setHeader('Content-Type', $type . ($charset !== null && $charset !== '' ? '; charset=' . $charset : ''));
    }

    #[\Override]
    public function redirect(string $url, int $code = self::S302_Found): void
    {
        $this->setCode($code);
        $this->setHeader('Location', $url);
    }

    #[\Override]
    public function setExpiration(?string $expire): static
    {
        $seconds = $expire === null || $expire === '' ? null : (ctype_digit($expire) ? (int) $expire : (int) strtotime($expire) - time());
        $this->setHeader('Pragma', null);
        if ($seconds === null || $seconds <= 0) {
            return $this->setHeader('Cache-Control', self::CACHE_OFF)->setHeader('Expires', self::LONG_AGO);
        }

        return $this->setHeader('Cache-Control', 'max-age=' . $seconds)
            ->setHeader('Expires', gmdate('D, d M Y H:i:s', time() + $seconds) . ' GMT');
    }

    #[\Override]
    public function isSent(): bool
    {
        return false;
    }

    #[\Override]
    public function getHeader(string $header): ?string
    {
        $values = $this->headers[strtolower($header)]['values'] ?? null;
        return $values === null ? null : $values[0];
    }

    #[\Override]
    public function getHeaders(): array
    {
        $headers = [];
        foreach ($this->headers as ['name' => $name, 'values' => $values]) {
            $headers[$name] = $values[0];
        }
        return $headers;
    }

    #[\Override]
    public function setCookie(
        string $name,
        string $value,
        string|int|\DateTimeInterface|null $expire,
        ?string $path = null,
        ?string $domain = null,
        ?bool $secure = null,
        ?bool $httpOnly = null,
    ): static {
        $cookie = $name . '=' . rawurlencode($value);
        if ($expire !== null && $expire !== 0) {
            $time = match (true) {
                $expire instanceof \DateTimeInterface => $expire->getTimestamp(),
                is_int($expire) => time() + $expire,
                default => (new \DateTimeImmutable($expire))->getTimestamp(),
            };
            $cookie .= '; expires=' . gmdate('D, d M Y H:i:s', $time) . ' GMT; Max-Age=' . max(0, $time - time());
        }
        $cookie .= '; path=' . ($path ?? '/')
            . ($domain === null || $domain === '' ? '' : '; domain=' . $domain)
            . ($secure === true ? '; secure' : '')
            . ($httpOnly ?? true ? '; HttpOnly' : '');

        return $this->addHeader('Set-Cookie', $cookie);
    }

    #[\Override]
    public function deleteCookie(string $name, ?string $path = null, ?string $domain = null, ?bool $secure = null): void
    {
        $this->setCookie($name, '', -1, $path, $domain, $secure);
    }

    /**
     * @return array<string, list<string>>
     */
    public function recordedHeaders(): array
    {
        $headers = [];
        foreach ($this->headers as ['name' => $name, 'values' => $values]) {
            $headers[$name] = $values;
        }
        return $headers;
    }
}
