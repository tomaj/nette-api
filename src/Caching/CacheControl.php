<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Caching;

use InvalidArgumentException;
use Stringable;

/**
 * The value of a Cache-Control header (RFC 9111). Every method returns a new object:
 * CacheControl::private()->maxAge(60)->mustRevalidate()
 */
final readonly class CacheControl implements Stringable
{
    /**
     * @param array<string, string> $directives by the name of the directive, in the order they are sent
     */
    private function __construct(private array $directives)
    {
    }

    public static function create(): self
    {
        return new self([]);
    }

    public static function public(): self
    {
        return new self(['public' => 'public']);
    }

    public static function private(): self
    {
        return new self(['private' => 'private']);
    }

    /**
     * A header value as text, for example "no-store" or "public, max-age=60"
     *
     * @throws InvalidArgumentException when it is not a list of directives
     */
    public static function fromString(string $value): self
    {
        $pattern = '~\G[ \t]*(([a-z0-9-]+)(?:=(?:"[^"\x00-\x1F\x7F]*"|[a-z0-9._-]+))?)[ \t]*(,|$)~iD';
        $directives = [];
        $offset = 0;
        do {
            if (preg_match($pattern, $value, $match, 0, $offset) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    "'%s' is not a Cache-Control value. Write directives separated by commas, for example 'no-store' or 'private, max-age=60'.",
                    addcslashes($value, "\0..\37\177"),
                ));
            }
            $directives[strtolower($match[2])] = $match[1];
            $offset += strlen($match[0]);
        } while ($match[3] === ',');

        return new self($directives);
    }

    public function maxAge(int $seconds): self
    {
        return $this->seconds('max-age', $seconds);
    }

    /** max-age for shared caches (proxies, CDNs) only */
    public function sharedMaxAge(int $seconds): self
    {
        return $this->seconds('s-maxage', $seconds);
    }

    public function staleWhileRevalidate(int $seconds): self
    {
        return $this->seconds('stale-while-revalidate', $seconds);
    }

    public function staleIfError(int $seconds): self
    {
        return $this->seconds('stale-if-error', $seconds);
    }

    /** a cache may keep the response but has to revalidate it before every use */
    public function noCache(): self
    {
        return $this->with('no-cache', 'no-cache');
    }

    /** no cache may keep the response */
    public function noStore(): self
    {
        return $this->with('no-store', 'no-store');
    }

    public function noTransform(): self
    {
        return $this->with('no-transform', 'no-transform');
    }

    public function mustRevalidate(): self
    {
        return $this->with('must-revalidate', 'must-revalidate');
    }

    public function proxyRevalidate(): self
    {
        return $this->with('proxy-revalidate', 'proxy-revalidate');
    }

    public function immutable(): self
    {
        return $this->with('immutable', 'immutable');
    }

    #[\Override]
    public function __toString(): string
    {
        return implode(', ', $this->directives);
    }

    private function seconds(string $name, int $seconds): self
    {
        if ($seconds < 0) {
            throw new InvalidArgumentException(sprintf('%s is a number of seconds from 0, %d given.', $name, $seconds));
        }

        return $this->with($name, $name . '=' . $seconds);
    }

    private function with(string $name, string $directive): self
    {
        $directives = $this->directives;
        $directives[$name] = $directive;

        return new self($directives);
    }
}
