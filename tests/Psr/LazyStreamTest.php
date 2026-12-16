<?php

declare(strict_types=1);

namespace Tomaj\NetteApi\Test\Psr;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Tomaj\NetteApi\Psr\LazyStream;

/**
 * The body of the PSR-7 request is opened when a middleware first touches it and is then the stream it opens.
 */
final class LazyStreamTest extends TestCase
{
    private int $opened = 0;

    private function stream(): LazyStream
    {
        return new LazyStream(function (): StreamInterface {
            $this->opened++;
            return new Psr17Factory()->createStream('abcdef');
        });
    }

    public function testTheSourceIsOpenedOnceAtTheFirstCall(): void
    {
        $stream = $this->stream();
        $this->assertSame(0, $this->opened);

        $stream->getSize();
        $stream->tell();

        $this->assertSame(1, $this->opened);
    }

    public function testEveryCallIsTheCallOfTheOpenedStream(): void
    {
        $stream = $this->stream();

        $this->assertSame(6, $stream->getSize());
        $this->assertTrue($stream->isSeekable());
        $this->assertTrue($stream->isReadable());
        $this->assertTrue($stream->isWritable());
        $this->assertSame(0, $stream->tell());
        $this->assertSame('ab', $stream->read(2));
        $this->assertSame(2, $stream->tell());
        $this->assertFalse($stream->eof());
        $stream->seek(4);
        $this->assertSame('ef', $stream->getContents());
        $this->assertTrue($stream->eof());
        $stream->rewind();
        $this->assertSame('a', $stream->read(1));
        $this->assertSame('abcdef', (string) $stream);
        $this->assertSame('w+b', $stream->getMetadata('mode'));
        $this->assertSame('w+b', $stream->getMetadata()['mode']);
        $stream->seek(0, SEEK_END);
        $this->assertSame(1, $stream->write('g'));
        $this->assertSame('abcdefg', (string) $stream);
    }

    public function testCloseAndDetachReachTheOpenedStream(): void
    {
        $closed = $this->stream();
        $closed->close();
        $this->assertNull($closed->getSize());

        $detached = $this->stream();
        $this->assertIsResource($detached->detach());
        $this->assertNull($detached->getSize());
    }
}
