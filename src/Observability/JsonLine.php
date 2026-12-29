<?php

declare(strict_types=1);

namespace Orbel\Observability;

/**
 * Never longer than what a pipe takes at once, so that the lines of two threads do not mix.
 *
 * @internal
 */
final class JsonLine
{
    public const int LONGEST_VALUE = 1_024;

    private const int LONGEST_LINE = 4_096;

    public const string TRUNCATED = 'truncated';

    private const string CUT = '"' . self::TRUNCATED . '":true';

    public const string HIDDEN = '[redacted]';

    private const int JSON = JSON_THROW_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE;

    /** @var list<string> */
    private array $parts = [];

    private int $size;

    private bool $isCut = false;

    private function __construct()
    {
        $this->size = strlen('{,' . self::CUT . "}\n");
    }

    /** @param array<string, mixed> $fields the most important first: those that do not fit are left out */
    public static function of(array $fields): string
    {
        $line = new self();

        foreach ($fields as $name => $value) {
            $line->add((string) $name, $value);
        }

        return $line->text();
    }

    private function add(string $name, mixed $value): void
    {
        if ($name === self::TRUNCATED) {
            $this->isCut = $this->isCut || $value === true;

            return;
        }

        $part = self::json($name) . ':' . $this->value($value);
        $size = strlen($part) + 1;

        if ($this->size + $size > self::LONGEST_LINE) {
            $this->isCut = true;

            return;
        }

        $this->parts[] = $part;
        $this->size += $size;
    }

    private function text(): string
    {
        $parts = $this->isCut ? [...$this->parts, self::CUT] : $this->parts;

        return '{' . implode(',', $parts) . "}\n";
    }

    private function value(mixed $value): string
    {
        return match (true) {
            is_string($value) => $this->shortened($value),
            is_float($value) && !is_finite($value) => self::json(sprintf('%f', $value)),
            is_scalar($value) || $value === null => self::json($value),
            default => self::json(self::HIDDEN),
        };
    }

    private function shortened(string $value): string
    {
        $kept = self::cut($value, self::LONGEST_VALUE);
        $this->isCut = $this->isCut || $kept !== $value;

        return self::json($kept);
    }

    public static function cut(string $text, int $longest): string
    {
        $kept = mb_strcut($text, 0, $longest, 'UTF-8');
        $size = self::size($kept);

        while ($size > $longest) {
            $kept = mb_strcut($kept, 0, intdiv(strlen($kept) * $longest, $size), 'UTF-8');
            $size = self::size($kept);
        }

        return $kept;
    }

    /** One byte received can take six in JSON. */
    public static function size(string $text): int
    {
        return strlen(self::json($text)) - strlen('""');
    }

    private static function json(bool|float|int|string|null $value): string
    {
        return json_encode($value, self::JSON);
    }
}
