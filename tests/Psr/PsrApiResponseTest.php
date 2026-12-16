<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Tests\Psr;

use Nette\Http\Request;
use Nette\Http\Response;
use Nette\Http\UrlScript;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Tomaj\NetteApi\Psr\PsrApiResponse;

/**
 * Intent: the body of a response made by a middleware reaches the client whole, wherever its stream was left.
 */
final class PsrApiResponseTest extends TestCase
{
    private function send(PsrApiResponse $response): string
    {
        ob_start();
        $response->send(new Request(new UrlScript('https://api.example.com/', '/')), new Response());
        return (string) ob_get_clean();
    }

    public function testABodyThatMiddlewaresAlreadyReadIsSentFromItsStart(): void
    {
        $factory = new Psr17Factory();
        $body = $factory->createStream('{"queued":true}');
        $body->getContents();

        $this->assertSame('{"queued":true}', $this->send(new PsrApiResponse($factory->createResponse()->withBody($body))));
    }

    public function testABodyThatCannotBeRewoundIsSentAsItIs(): void
    {
        $inner = new Psr17Factory()->createStream('abc');
        $body = new readonly class ($inner) implements StreamInterface {
            public function __construct(private StreamInterface $inner)
            {
            }

            public function __toString(): string
            {
                return (string) $this->inner;
            }

            public function close(): void
            {
                $this->inner->close();
            }

            public function detach()
            {
                return $this->inner->detach();
            }

            public function getSize(): ?int
            {
                return $this->inner->getSize();
            }

            public function tell(): int
            {
                return $this->inner->tell();
            }

            public function eof(): bool
            {
                return $this->inner->eof();
            }

            public function isSeekable(): bool
            {
                return false;
            }

            public function seek(int $offset, int $whence = SEEK_SET): void
            {
                throw new \RuntimeException('not seekable');
            }

            public function rewind(): void
            {
                throw new \RuntimeException('not seekable');
            }

            public function isWritable(): bool
            {
                return false;
            }

            public function write(string $string): int
            {
                throw new \RuntimeException('not writable');
            }

            public function isReadable(): bool
            {
                return true;
            }

            public function read(int $length): string
            {
                return $this->inner->read($length);
            }

            public function getContents(): string
            {
                return $this->inner->getContents();
            }

            public function getMetadata(?string $key = null)
            {
                return $this->inner->getMetadata($key);
            }
        };

        $this->assertSame('abc', $this->send(new PsrApiResponse(new Psr17Factory()->createResponse()->withBody($body))));
    }

    public function testALargeBodyIsReadInChunksOf8192Bytes(): void
    {
        $reads = [];
        $inner = new Psr17Factory()->createStream(str_repeat('x', 20000));
        $body = new class ($inner, $reads) implements StreamInterface {
            /** @param list<int> $reads */
            public function __construct(private readonly StreamInterface $inner, private array &$reads)
            {
            }

            public function __toString(): string
            {
                return (string) $this->inner;
            }

            public function close(): void
            {
                $this->inner->close();
            }

            public function detach()
            {
                return $this->inner->detach();
            }

            public function getSize(): ?int
            {
                return $this->inner->getSize();
            }

            public function tell(): int
            {
                return $this->inner->tell();
            }

            public function eof(): bool
            {
                return $this->inner->eof();
            }

            public function isSeekable(): bool
            {
                return $this->inner->isSeekable();
            }

            public function seek(int $offset, int $whence = SEEK_SET): void
            {
                $this->inner->seek($offset, $whence);
            }

            public function rewind(): void
            {
                $this->inner->rewind();
            }

            public function isWritable(): bool
            {
                return false;
            }

            public function write(string $string): int
            {
                throw new \RuntimeException('not writable');
            }

            public function isReadable(): bool
            {
                return true;
            }

            public function read(int $length): string
            {
                $data = $this->inner->read($length);
                $this->reads[] = strlen($data);
                return $data;
            }

            public function getContents(): string
            {
                return $this->inner->getContents();
            }

            public function getMetadata(?string $key = null)
            {
                return $this->inner->getMetadata($key);
            }
        };

        $this->assertSame(str_repeat('x', 20000), $this->send(new PsrApiResponse(new Psr17Factory()->createResponse()->withBody($body))));
        $this->assertSame([8192, 8192, 3616], $reads);
    }
}
