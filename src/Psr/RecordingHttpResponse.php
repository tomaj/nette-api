<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Nette\Http\IResponse;
use Nette\Http\Response as HttpResponse;
use Nette\InvalidArgumentException;

/**
 * An HTTP response that only remembers what a response of this library sends, so HttpBridge can turn it into a PSR-7 response.
 * Nette\Http\Response is final and calls header(), which cannot be undone, so it cannot record.
 * HttpBridge::toNette() takes it in place of the Nette response, which lets a test read what was sent and removed.
 *
 * @internal
 */
final class RecordingHttpResponse implements IResponse
{
    /** the Cache-Control of a response that sends setExpiration(null) */
    public const string CACHE_OFF = 's-maxage=0, max-age=0, must-revalidate';

    private const string LONG_AGO = 'Mon, 23 Jan 1978 10:00:00 GMT';

    private const int TIMESTAMP_FROM = 1_000_000_000;

    private int $code = self::S200_OK;

    private readonly string $cookiePath;

    private readonly string $cookieDomain;

    private readonly bool $cookieSecure;

    /** @var array<string, array{name: string, values: list<string>}> keyed by the lower-case name */
    private array $headers = [];

    /**
     * @param HttpResponse|null $defaults the response that sends the answer, its cookie path, domain and secure flag are the defaults of the cookies
     */
    public function __construct(?HttpResponse $defaults = null)
    {
        $this->cookiePath = $defaults->cookiePath ?? '/';
        $this->cookieDomain = $defaults->cookieDomain ?? '';
        $this->cookieSecure = $defaults->cookieSecure ?? false;
    }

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
        if (preg_match('#^https?:|^\s*+[a-z0-9+.-]*+[^:]#i', $url) === 1) {
            echo '<h1>Redirect</h1>' . "\n\n" . '<p><a href="' . htmlspecialchars($url, ENT_IGNORE | ENT_QUOTES, 'UTF-8') . '">Please click here to continue</a>.</p>';
        }
    }

    public function sendAsFile(string $fileName): static
    {
        return $this->setHeader('Content-Disposition', 'attachment; filename="' . str_replace('"', '', $fileName) . '"; filename*=utf-8\'\'' . rawurlencode($fileName));
    }

    #[\Override]
    public function setExpiration(?string $expire): static
    {
        $seconds = self::seconds($expire === '' ? null : $expire);
        $this->setHeader('Pragma', null);
        if ($seconds === null || $seconds <= 0) {
            return $this->setHeader('Cache-Control', self::CACHE_OFF)->setHeader('Expires', self::LONG_AGO);
        }

        return $this->setHeader('Cache-Control', 'max-age=' . $seconds)->setHeader('Expires', self::date(time() + $seconds));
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

    /**
     * Writes the same cookie as Nette\Http\Response, with the cookie settings of the response it takes the defaults from
     */
    #[\Override]
    public function setCookie(
        string $name,
        string $value,
        string|int|\DateTimeInterface|null $expire,
        ?string $path = null,
        ?string $domain = null,
        ?bool $secure = null,
        ?bool $httpOnly = null,
        \BackedEnum|string|null $sameSite = null,
        bool $partitioned = false,
    ): static {
        $sameSite = ($sameSite instanceof \BackedEnum ? $sameSite->value : $sameSite) ?? 'Lax';
        [$path, $domain] = [
            $path ?? ($domain === null ? $this->cookiePath : '/'),
            $domain ?? ($path === null ? $this->cookieDomain : ''),
        ];
        if ($name === '' || preg_match('#[=,; \t\r\n\x0B\x0C]#', $name) === 1) {
            throw new InvalidArgumentException("Cookie name must not be empty or contain '=', ',', ';', whitespace or control characters, '$name' given.");
        }
        foreach ([$path, $domain, $sameSite] as $part) {
            if (preg_match('#[,; \t\r\n\x0B\x0C]#', (string) $part) === 1) {
                throw new InvalidArgumentException("Cookie path, domain and sameSite must not contain ',', ';', whitespace or control characters.");
            }
        }

        $seconds = self::seconds($expire === 0 ? null : $expire);
        $secure = $sameSite === 'None' || $partitioned || ($secure ?? $this->cookieSecure);

        return $this->addHeader('Set-Cookie', $name . '=' . rawurlencode($value)
            . ($seconds === null ? '' : '; expires=' . self::date(time() + $seconds) . '; Max-Age=' . max(0, $seconds))
            . '; path=' . $path
            . ($domain === '' ? '' : '; domain=' . $domain)
            . ($secure ? '; secure' : '')
            . (($httpOnly ?? true) ? '; HttpOnly' : '')
            . '; SameSite=' . $sameSite
            . ($partitioned ? '; Partitioned' : ''));
    }

    #[\Override]
    public function deleteCookie(string $name, ?string $path = null, ?string $domain = null, ?bool $secure = null): void
    {
        $this->setCookie($name, '', -1, $path, $domain, $secure);
    }

    /**
     * Seconds from now: a number below 1e9 is relative, a larger one is a timestamp, as in nette/http 3.4
     */
    private static function seconds(string|int|\DateTimeInterface|null $expire): ?int
    {
        return match (true) {
            $expire === null => null,
            $expire instanceof \DateTimeInterface => $expire->getTimestamp() - time(),
            is_int($expire) || filter_var($expire, FILTER_VALIDATE_INT) !== false => self::relative((int) $expire),
            default => (new \DateTimeImmutable($expire))->getTimestamp() - time(),
        };
    }

    private static function relative(int $seconds): int
    {
        return $seconds >= self::TIMESTAMP_FROM ? $seconds - time() : $seconds;
    }

    private static function date(int $timestamp): string
    {
        return gmdate('D, d M Y H:i:s', $timestamp) . ' GMT';
    }

    /**
     * @return array<array-key, list<string>> by the header name, which PHP turns into an int for a name of digits only, such as 123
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
