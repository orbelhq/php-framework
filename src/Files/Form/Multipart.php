<?php

declare(strict_types=1);

namespace Orbel\Files\Form;

use Closure;
use Generator;
use Iterator;

/**
 * Reads a body `multipart/form-data` piece by piece (RFC 7578).
 *
 * @internal
 */
final class Multipart
{
    private const string BOUNDARY = '/;\s*boundary=(?|"([A-Za-z0-9\'()+_,.\/:=? -]{0,69}[A-Za-z0-9\'()+_,.\/:=?-])"'
        . '|([A-Za-z0-9\'+_.-]{1,70}))\s*(?:;|\z)/i';

    private const int MOST_BYTES_OF_A_HEAD = 8_192;

    /** What was received, and not read yet. The first line has no end of line before it. */
    private string $waiting = "\r\n";

    private readonly string $separator;

    /**
     * @param Iterator<string> $pieces of the body
     * @throws UnreadableForm
     */
    public function __construct(private readonly Iterator $pieces, string $contentType)
    {
        if (preg_match(self::BOUNDARY, $contentType, $found) !== 1) {
            throw new UnreadableForm('Its type has no boundary.');
        }

        $this->separator = "\r\n--{$found[1]}";
        $this->pieces->rewind();
        $this->readUntil($this->separator, static function (): void {});
    }

    /**
     * @return Generator<FormPart> each one is read with `read()` before the next one
     * @throws UnreadableForm
     */
    public function parts(): Generator
    {
        while ($this->hasAnother()) {
            yield FormPart::of($this->head());
        }
    }

    /** What follows a boundary says it. */
    private function hasAnother(): bool
    {
        while (strlen($this->waiting) < 2) {
            $this->receive();
        }

        $end = substr($this->waiting, 0, 2);
        $this->waiting = substr($this->waiting, 2);

        return match ($end) {
            '--' => false,
            "\r\n" => true,
            default => throw new UnreadableForm('A boundary does not end its line.'),
        };
    }

    /**
     * @param Closure(string): void $take receives each piece of the part that `parts()` gave
     * @throws UnreadableForm
     */
    public function read(Closure $take): void
    {
        $this->readUntil($this->separator, $take);
    }

    private function head(): string
    {
        // Without any header, the empty line comes at once.
        $this->waiting = "\r\n{$this->waiting}";
        $head = '';
        $this->readUntil("\r\n\r\n", static function (string $piece) use (&$head): void {
            $head .= $piece;

            if (strlen($head) > self::MOST_BYTES_OF_A_HEAD) {
                throw new UnreadableForm('The headers of a part are too long.');
            }
        });

        return $head;
    }

    /** @param Closure(string): void $take */
    private function readUntil(string $mark, Closure $take): void
    {
        while (!str_contains($this->waiting, $mark)) {
            // The mark can begin at the end of this piece.
            $sure = max(0, strlen($this->waiting) - strlen($mark) + 1);
            $take(substr($this->waiting, 0, $sure));
            $this->waiting = substr($this->waiting, $sure);
            $this->receive();
        }

        $before = (string) strstr($this->waiting, $mark, before_needle: true);
        $this->waiting = substr($this->waiting, strlen($before) + strlen($mark));
        $take($before);
    }

    private function receive(): void
    {
        if (!$this->pieces->valid()) {
            throw new UnreadableForm('It stops before its last boundary.');
        }

        $this->waiting .= $this->pieces->current();
        $this->pieces->next();
    }
}
