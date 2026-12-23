<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Filesystem;

use Nyholm\Psr7\Stream;
use Orbel\Filesystem\Blocks;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class BlocksTest extends TestCase
{
    public function testAStreamIsReadFromItsStartInBlocks(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->expects(self::once())->method('rewind');
        $stream->method('eof')->willReturn(false);
        $stream->expects(self::exactly(2))->method('read')
            ->with(self::callback(static fn(int $length): bool => in_array($length, [Blocks::SIZE, 10], true)))
            ->willReturn(str_repeat('a', Blocks::SIZE), str_repeat('b', 10));

        self::assertSame(str_repeat('a', Blocks::SIZE) . str_repeat('b', 10), Blocks::head($stream, Blocks::SIZE + 10));
    }

    public function testTheHeadStartsAtTheFirstByte(): void
    {
        $stream = Stream::create('abcdef');
        $stream->read(5);

        self::assertSame('abc', Blocks::head($stream, 3));
    }

    public function testTheLimitCanEndInsideABlockOrAtItsEnd(): void
    {
        $stream = Stream::create(str_repeat('a', Blocks::SIZE * 2));

        self::assertSame(Blocks::SIZE + 1, strlen(Blocks::head($stream, Blocks::SIZE + 1)));
        self::assertSame(Blocks::SIZE, strlen(Blocks::head($stream, Blocks::SIZE)));
        self::assertSame('abc', Blocks::head(Stream::create('abc'), 10));
    }

    public function testTheHashIsThatOfTheWholeStreamWhichIsReadAgain(): void
    {
        $text = str_repeat('a', Blocks::SIZE) . 'end';
        $stream = Stream::create($text);
        $stream->read(5);

        self::assertSame(hash('sha256', $text), Blocks::hash($stream));
        self::assertSame($text, $stream->getContents());
    }

    public function testAShortReadIsFollowedByTheNextOne(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects(self::never())->method('rewind');
        $stream->method('eof')->willReturn(false, false, true);
        $stream->expects(self::exactly(2))->method('read')->willReturn('ab', 'cd');

        self::assertSame('abcd', Blocks::head($stream, 10));
    }
}
