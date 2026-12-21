<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Http\MimeType;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class MimeTypeTest extends TestCase
{
    public function testOnlyTheFirstBytesAreReadBetweenTwoRewinds(): void
    {
        $stream = $this->pngReadInOneBlock();

        self::assertSame('image/png', MimeType::of(new UploadedFile($stream, 20_000, UPLOAD_ERR_OK)));
    }

    public function testAStreamThatCannotBeReadAgainIsOfNoKnownType(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects(self::never())->method('read');

        self::assertSame('application/octet-stream', MimeType::of(new UploadedFile($stream, 10, UPLOAD_ERR_OK)));
    }

    public function testATextIsNotAnImageWhateverItsName(): void
    {
        $file = new UploadedFile(Stream::create('<?php echo 1;'), 13, UPLOAD_ERR_OK, 'photo.png', 'image/png');

        self::assertSame('text/x-php', MimeType::of($file));
    }

    /**
     * A stream of a PNG that expects to be rewound twice and read once, in one block, and never whole.
     */
    private function pngReadInOneBlock(): StreamInterface
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isSeekable')->willReturn(true);
        $stream->expects(self::exactly(2))->method('rewind');
        $stream->method('eof')->willReturn(false, true);
        $stream->expects(self::once())->method('read')->with(8192)->willReturn(self::png());
        $stream->expects(self::never())->method('getContents');
        $stream->expects(self::never())->method('__toString');

        return $stream;
    }

    private static function png(): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9'
            . 'awAAAABJRU5ErkJggg==', true);
        self::assertIsString($png);

        return $png;
    }
}
