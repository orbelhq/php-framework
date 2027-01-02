<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use JsonException;
use Orbel\Validation\JsonNumber;
use stdClass;

/**
 * Reads JSON as PHP does, but never makes a float: `12.5` keeps the digits that were sent (B43).
 *
 * @internal
 */
final class ExactJson
{
    private const int DEEPEST = 512;

    private int $position = 0;

    private function __construct(private readonly string $text) {}

    /** @throws JsonException */
    public static function read(string $text): mixed
    {
        // Once PHP accepted the text, no sign of it needs another check.
        json_decode($text, depth: self::DEEPEST, flags: JSON_THROW_ON_ERROR);

        return new self($text)->value();
    }

    /**
     * @return array<mixed> an object or a list, where a number that is not an int is the text of its digits
     * @throws JsonException
     */
    public static function readArrays(string $text): array
    {
        $read = self::inArrays(self::read($text));

        return is_array($read) ? $read : throw new JsonException('Not an object or a list.');
    }

    private static function inArrays(mixed $read): mixed
    {
        return match (true) {
            $read instanceof stdClass => array_map(self::inArrays(...), get_object_vars($read)),
            is_array($read) => array_map(self::inArrays(...), $read),
            $read instanceof JsonNumber => $read->digits,
            default => $read,
        };
    }

    private function value(): mixed
    {
        $this->skipSpaces();

        return match ($this->sign()) {
            '{' => $this->object(),
            '[' => $this->list(),
            '"' => $this->text(),
            't', 'f', 'n' => $this->word(),
            default => $this->number(),
        };
    }

    private function sign(): string
    {
        return $this->text[$this->position];
    }

    private function skipSpaces(): void
    {
        $this->position += strspn($this->text, " \t\r\n", $this->position);
    }

    private function skipSign(): void
    {
        $this->position++;
        $this->skipSpaces();
    }

    private function object(): stdClass
    {
        $fields = [];

        for ($this->skipSign(); $this->sign() !== '}'; $this->skipComma()) {
            $name = $this->text();
            $this->skipSpaces();
            $this->skipSign();
            $fields[$name] = $this->value();
        }

        $this->position++;

        return (object) $fields;
    }

    /** @return list<mixed> */
    private function list(): array
    {
        $items = [];

        for ($this->skipSign(); $this->sign() !== ']'; $this->skipComma()) {
            $items[] = $this->value();
        }

        $this->position++;

        return $items;
    }

    private function skipComma(): void
    {
        $this->skipSpaces();

        if ($this->sign() === ',') {
            $this->skipSign();
        }
    }

    private function text(): string
    {
        $end = $this->position + 1;
        $end += strcspn($this->text, '"\\', $end);

        while ($this->text[$end] === '\\') {
            $end += 2;
            $end += strcspn($this->text, '"\\', $end);
        }

        $text = json_decode($this->until($end + 1));

        return is_string($text) ? $text : throw new JsonException('Not a text.');
    }

    private function word(): ?bool
    {
        return match ($this->until($this->position + strspn($this->text, 'truefalsn', $this->position))) {
            'true' => true,
            'false' => false,
            default => null,
        };
    }

    private function number(): int|JsonNumber
    {
        $digits = $this->until($this->position + strspn($this->text, '+-.eE0123456789', $this->position));
        $whole = filter_var($digits, FILTER_VALIDATE_INT);

        return $whole === false ? new JsonNumber($digits) : $whole;
    }

    private function until(int $end): string
    {
        $start = $this->position;
        $this->position = $end;

        return substr($this->text, $start, $end - $start);
    }
}
