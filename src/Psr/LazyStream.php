<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Psr;

use Psr\Http\Message\StreamInterface;

/**
 * A stream that opens its source on the first call, so a request body that no middleware reads is never loaded into memory.
 *
 * @internal
 */
final class LazyStream implements StreamInterface
{
    private ?StreamInterface $stream = null;

    /**
     * @param \Closure(): StreamInterface $open
     */
    public function __construct(private readonly \Closure $open)
    {
    }

    private function stream(): StreamInterface
    {
        return $this->stream ??= ($this->open)();
    }

    #[\Override]
    public function __toString(): string
    {
        return (string) $this->stream();
    }

    #[\Override]
    public function close(): void
    {
        $this->stream()->close();
    }

    #[\Override]
    public function detach()
    {
        return $this->stream()->detach();
    }

    #[\Override]
    public function getSize(): ?int
    {
        return $this->stream()->getSize();
    }

    #[\Override]
    public function tell(): int
    {
        return $this->stream()->tell();
    }

    #[\Override]
    public function eof(): bool
    {
        return $this->stream()->eof();
    }

    #[\Override]
    public function isSeekable(): bool
    {
        return $this->stream()->isSeekable();
    }

    #[\Override]
    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        $this->stream()->seek($offset, $whence);
    }

    #[\Override]
    public function rewind(): void
    {
        $this->stream()->rewind();
    }

    #[\Override]
    public function isWritable(): bool
    {
        return $this->stream()->isWritable();
    }

    #[\Override]
    public function write(string $string): int
    {
        return $this->stream()->write($string);
    }

    #[\Override]
    public function isReadable(): bool
    {
        return $this->stream()->isReadable();
    }

    #[\Override]
    public function read(int $length): string
    {
        return $this->stream()->read($length);
    }

    #[\Override]
    public function getContents(): string
    {
        return $this->stream()->getContents();
    }

    #[\Override]
    public function getMetadata(?string $key = null)
    {
        return $this->stream()->getMetadata($key);
    }
}
