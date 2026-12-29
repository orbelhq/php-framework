<?php

declare(strict_types=1);

namespace Orbel\Http;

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

    private const string TEXT = '/\G"([^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+)"/s';

    /** @var list<array<string, true>> the keys of each object or list that is open */
    private array $open = [];

    private string $last = '';

    private int $position = 0;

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
            preg_match(self::TEXT, $this->text, $part, 0, $this->position);
            $this->last = $part[1] ?? '';
            $this->position += strlen($this->last) + 2;

            return false;
        }

        $this->position++;

        match ($sign) {
            '{', '[' => $this->open[] = [],
            '}', ']' => array_pop($this->open),
            default => null,
        };

        return $sign === ':' && $this->keep($this->last);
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
