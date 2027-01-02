<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use JsonException;
use stdClass;

/**
 * A key that is there twice is refused: a filter in front of the API could read the other one.
 *
 * @internal
 */
final class JsonBody
{
    /** PHP counts one level more than the brackets. */
    private const int DEEPEST = 65;

    /** @var list<array<string, true>> the keys of each object or list that is open */
    private array $open = [];

    private int $position = 0;

    /** Where the last text starts and ends: a copy of each one would double the memory of a large body. */
    private int $start = 0;

    private int $end = 0;

    private function __construct(private readonly string $text) {}

    /** @throws JsonException */
    public static function read(string $text): stdClass
    {
        $body = json_decode($text, false, self::DEEPEST, JSON_THROW_ON_ERROR);

        if (!$body instanceof stdClass || new self($text)->repeats()) {
            throw new JsonException('Not one object that says each key once.');
        }

        return $body;
    }

    /** Read piece by piece, because a list of all the pieces takes too much memory. */
    private function repeats(): bool
    {
        $length = strlen($this->text);

        while (true) {
            $this->position += strcspn($this->text, '"{}[]:', $this->position);

            if ($this->position >= $length) {
                return false;
            }

            if ($this->isKnownKey($this->text[$this->position])) {
                return true;
            }
        }
    }

    private function isKnownKey(string $sign): bool
    {
        if ($sign === '"') {
            $this->skipText();

            return false;
        }

        $this->position++;

        match ($sign) {
            '{', '[' => $this->open[] = [],
            '}', ']' => array_pop($this->open),
            default => null,
        };

        return $sign === ':' && $this->keep(substr($this->text, $this->start, $this->end - $this->start));
    }

    private function skipText(): void
    {
        $this->start = $this->position + 1;
        $this->end = $this->start + strcspn($this->text, '"\\', $this->start);

        while ($this->text[$this->end] === '\\') {
            $escaped = $this->end + 2;
            $this->end = $escaped + strcspn($this->text, '"\\', $escaped);
        }

        $this->position = $this->end + 1;
    }

    private function keep(string $key): bool
    {
        // The same key can be written with or without escapes.
        $key = json_encode(json_decode("\"{$key}\""), JSON_THROW_ON_ERROR);
        $object = count($this->open) - 1;
        $isKnown = isset($this->open[$object][$key]);
        $this->open[$object][$key] = true;

        return $isKnown;
    }
}
