<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Deprecation;

/**
 * The announced end of an endpoint: when it was deprecated, when it stops working, where clients read how to migrate
 * and what replaces it. It becomes the Deprecation (RFC 9745), Sunset (RFC 8594) and Link headers of every response of the endpoint.
 *
 * It is not PHP's #[\Deprecated], which marks code for developers: this one is a promise to the clients of the API.
 * Dates are written Y-m-d (midnight UTC) or Y-m-d\TH:i:sP, for example 2027-06-30 or 2027-06-30T12:00:00+02:00.
 */
final readonly class Deprecation
{
    public \DateTimeImmutable $since;

    public ?\DateTimeImmutable $sunset;

    /** the address of the replacement as sent in Link: an absolute URL or a path */
    public ?string $successor;

    /**
     * @param string|\DateTimeInterface $since when the endpoint was or will be deprecated
     * @param string|\DateTimeInterface|null $sunset when the endpoint stops working, not before $since
     * @param string|null $link an absolute http(s) URL of the page that tells clients how to migrate
     * @param string|null $replacement an absolute URL or a path of the endpoint that replaces it, optionally after a method: 'GET /v2/users'
     * @throws \InvalidArgumentException
     */
    public function __construct(
        string|\DateTimeInterface $since,
        string|\DateTimeInterface|null $sunset = null,
        public ?string $link = null,
        public ?string $replacement = null,
    ) {
        $this->since = self::date($since, 'since');
        $this->sunset = $sunset === null ? null : self::date($sunset, 'sunset');
        if ($this->sunset !== null && $this->sunset < $this->since) {
            throw new \InvalidArgumentException(sprintf(
                "The sunset '%s' is before since '%s'. An endpoint cannot stop working before it is deprecated; move sunset after since.",
                $this->sunset->format(\DATE_ATOM),
                $this->since->format(\DATE_ATOM),
            ));
        }
        if ($link !== null && preg_match('~^https?://[^\s<>"]+$~i', $link) !== 1) {
            throw new \InvalidArgumentException(sprintf("The link '%s' is not an absolute http(s) URL without spaces, for example 'https://api.example.com/docs/migrate-v2'.", $link));
        }
        $this->successor = $replacement === null ? null : self::target($replacement);
    }

    /**
     * @return array{string, string|null, string|null, string|null} the arguments of the constructor, dates as ISO 8601
     */
    public function arguments(): array
    {
        return [$this->since->format(\DATE_ATOM), $this->sunset?->format(\DATE_ATOM), $this->link, $this->replacement];
    }

    /**
     * Deprecation, Sunset and Link; each name is sent only when the endpoint has the value
     *
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        $links = [];
        if ($this->link !== null) {
            $links[] = sprintf('<%s>; rel="deprecation"', $this->link);
        }
        if ($this->successor !== null) {
            $links[] = sprintf('<%s>; rel="successor-version"', $this->successor);
        }

        return [
            'Deprecation' => ['@' . $this->since->getTimestamp()],
            'Sunset' => $this->sunset === null ? [] : [$this->sunset->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T')],
            'Link' => $links,
        ];
    }

    /**
     * True from the sunset date on
     */
    public function isSunset(\DateTimeInterface $now): bool
    {
        return $this->sunset !== null && $now >= $this->sunset;
    }

    /**
     * One sentence for people: console, listing and the OpenAPI description
     */
    public function describe(): string
    {
        $text = 'Deprecated since ' . self::day($this->since) . '.';
        if ($this->sunset !== null) {
            $text .= ' Stops working on ' . self::day($this->sunset) . '.';
        }
        if ($this->replacement !== null) {
            $text .= ' Use ' . $this->replacement . ' instead.';
        }
        if ($this->link !== null) {
            $text .= ' Migration guide: ' . $this->link;
        }

        return $text;
    }

    /**
     * A date as written in the docs: the day when it is midnight UTC, otherwise the day and the time in UTC
     */
    private static function day(\DateTimeImmutable $date): string
    {
        $utc = $date->setTimezone(new \DateTimeZone('UTC'));
        return $utc->format('H:i:s') === '00:00:00' ? $utc->format('Y-m-d') : $utc->format('Y-m-d H:i:s') . ' UTC';
    }

    private static function date(string|\DateTimeInterface $value, string $name): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        $utc = new \DateTimeZone('UTC');
        foreach (['!Y-m-d', 'Y-m-d\TH:i:sP'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value, $utc);
            $errors = \DateTimeImmutable::getLastErrors();
            // getLastErrors() is false unless there was an error or a warning, such as for 2026-02-31 rolled over to March
            if ($date !== false && $errors === false) {
                return $date;
            }
        }

        throw new \InvalidArgumentException(sprintf("The %s '%s' is not a date. Write it as 2027-06-30 (midnight UTC) or 2027-06-30T12:00:00+02:00.", $name, $value));
    }

    private static function target(string $replacement): string
    {
        $target = preg_replace('~^[A-Z]+ ~', '', $replacement) ?? $replacement;
        if (preg_match('~^(?:/|https?://)[^\s<>"]*$~i', $target) !== 1) {
            throw new \InvalidArgumentException(sprintf("The replacement '%s' is neither a path nor an absolute http(s) URL, for example 'GET /v2/users' or 'https://api.example.com/v2/users'.", $replacement));
        }

        return $target;
    }
}
