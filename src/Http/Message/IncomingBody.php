<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Closure;
use Generator;
use SplFileObject;
use Throwable;

/**
 * What a caller sends after its headers. PHP keeps a large body in a file, so it can be read again.
 *
 * @internal
 */
final readonly class IncomingBody
{
    private const int PIECE = 65_536;

    /** @param Closure(): SplFileObject $open gives it from its start, each time */
    private function __construct(private Closure $open) {}

    public static function ofTheRequest(): self
    {
        return new self(static fn(): SplFileObject => new SplFileObject('php://input'));
    }

    public static function of(string $text): self
    {
        return new self(static function () use ($text): SplFileObject {
            $file = new SplFileObject('php://memory', 'w+');
            $file->fwrite($text);
            $file->rewind();

            return $file;
        });
    }

    /**
     * @return Generator<string> so that a large body is never whole in memory
     * @throws Problem when it has more bytes than that
     * @throws UnfinishedBody
     */
    public function pieces(int $maxBytes): Generator
    {
        $body = ($this->open)();

        for ($piece = self::piece($body); $piece !== ''; $piece = self::piece($body)) {
            $maxBytes -= strlen($piece);

            if ($maxBytes < 0) {
                throw Problem::tooLarge();
            }

            yield $piece;
        }
    }

    /**
     * @throws Problem when it has more bytes than that
     * @throws UnfinishedBody
     */
    public function text(int $maxBytes): string
    {
        return implode('', iterator_to_array($this->pieces($maxBytes), preserve_keys: false));
    }

    private static function piece(SplFileObject $body): string
    {
        try {
            return (string) $body->fread(self::PIECE);
        } catch (Throwable) {
            // FrankenPHP refuses to read a body that the caller did not finish.
            throw new UnfinishedBody();
        }
    }
}
