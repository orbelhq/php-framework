<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use Psr\Http\Message\StreamInterface;

/**
 * A stream read in blocks, so that a large body is never whole in memory.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Blocks
{
    /** The bytes read at a time. */
    public const int SIZE = 8192;

    /**
     * The first bytes of the stream, from its start when it can seek, up to the limit or its end.
     */
    public static function head(StreamInterface $stream, int $limit): string
    {
        self::rewind($stream);
        $head = '';

        while (!$stream->eof() && strlen($head) < $limit) {
            $head .= $stream->read(min(self::SIZE, $limit - strlen($head)));
        }

        return $head;
    }

    /**
     * The SHA-256 of the whole stream, which is left at its start when it can seek.
     */
    public static function hash(StreamInterface $stream): string
    {
        self::rewind($stream);
        $hash = hash_init('sha256');

        while (!$stream->eof()) {
            hash_update($hash, $stream->read(self::SIZE));
        }

        self::rewind($stream);

        return hash_final($hash);
    }

    /**
     * Goes back to the start of the stream, when it can.
     */
    public static function rewind(StreamInterface $stream): void
    {
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
    }
}
