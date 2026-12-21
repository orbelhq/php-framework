<?php

declare(strict_types=1);

namespace Orbel\Http;

use finfo;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The type of an uploaded file, read from its first bytes, never the one the client sent: a large upload is
 * not loaded in memory to be checked.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class MimeType
{
    /** The bytes that the signatures of file types fit in. */
    private const int HEAD_BYTES = 8192;

    /** The type of bytes that cannot be read again, or whose type is unknown. */
    private const string UNKNOWN = 'application/octet-stream';

    /**
     * The type of the file; a stream that cannot be read twice is of no known type.
     */
    public static function of(UploadedFileInterface $file): string
    {
        $stream = $file->getStream();

        if (!$stream->isSeekable()) {
            return self::UNKNOWN;
        }

        $stream->rewind();
        $head = $stream->read(self::HEAD_BYTES);
        $stream->rewind();
        $type = new finfo(FILEINFO_MIME_TYPE)->buffer($head);

        return $type === false ? self::UNKNOWN : $type;
    }
}
