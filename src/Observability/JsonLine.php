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
            is_scalar($value) => self::json($value),
            default => self::json(self::HIDDEN),
        };
    }

    /** One byte received can take six in JSON. */
    private function shortened(string $value): string
    {
        $kept = mb_strcut($value, 0, self::LONGEST_VALUE, 'UTF-8');
        $json = self::json($kept);

        while (strlen($json) - 2 > self::LONGEST_VALUE) {
            $kept = mb_strcut($kept, 0, intdiv(strlen($kept) * self::LONGEST_VALUE, strlen($json)), 'UTF-8');
            $json = self::json($kept);
        }

        $this->isCut = $this->isCut || strlen($kept) < strlen($value);

        return $json;
    }

    private static function json(bool|float|int|string $value): string
    {
        return json_encode($value, self::JSON);
    }
}
