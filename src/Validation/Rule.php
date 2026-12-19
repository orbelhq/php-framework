<?php

declare(strict_types=1);

namespace Orbel\Validation;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One parsed rule such as `max:80`. Each check returns an error message, or null when the value passes.
 */
final readonly class Rule
{
    private const NAMES = [
        'required', 'nullable', 'string', 'integer', 'numeric', 'boolean', 'array', 'email', 'url', 'date', 'uuid',
        'min', 'max', 'in',
    ];

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /**
     * @param list<string> $arguments
     */
    public function __construct(public string $name, public array $arguments = [])
    {
        if (!in_array($name, self::NAMES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown validation rule "%s".', $name));
        }
    }

    /**
     * @return list<self>
     */
    public static function parse(string $rules): array
    {
        $parsed = [];

        foreach (explode('|', $rules) as $rule) {
            [$name, $arguments] = array_pad(explode(':', trim($rule), 2), 2, '');
            $parsed[] = new self($name, $arguments === '' ? [] : explode(',', $arguments));
        }

        return $parsed;
    }

    /**
     * The rules of a partial update: every field becomes optional.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @return array<string, string>
     */
    public static function optional(array $rules): array
    {
        $optional = static fn(string $rule): string => implode('|', array_diff(explode('|', $rule), ['required']));

        return array_map($optional, $rules);
    }

    public function check(mixed $value): ?string
    {
        if ($this->name === 'min' || $this->name === 'max') {
            return $this->checkSize($value);
        }

        $passes = match ($this->name) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'numeric' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'array' => is_array($value),
            'email', 'url', 'date', 'uuid' => is_string($value) && $this->hasFormat($value),
            'in' => in_array($value, $this->arguments, true),
            default => true,
        };

        return $passes ? null : $this->message();
    }

    private function message(): string
    {
        return match ($this->name) {
            'integer' => 'must be an integer',
            'numeric' => 'must be a number',
            'email' => 'must be a valid email address',
            'url' => 'must be a valid http or https URL',
            'date' => 'must be a date such as 2026-12-31',
            'uuid' => 'must be a UUID',
            'in' => 'must be one of: ' . implode(', ', $this->arguments),
            default => 'must be a' . ($this->name === 'array' ? 'n ' : ' ') . $this->name,
        };
    }

    private function hasFormat(string $value): bool
    {
        return match ($this->name) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'date' => self::isDate($value),
            default => preg_match(self::UUID, $value) === 1,
        };
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function checkSize(mixed $value): ?string
    {
        $limit = (float) ($this->arguments[0] ?? 0);
        $size = self::size($value);

        if ($size === null) {
            return null;
        }

        $passes = $this->name === 'min' ? $size >= $limit : $size <= $limit;

        if ($passes) {
            return null;
        }

        $bound = $this->name === 'min' ? 'at least' : 'at most';

        return rtrim(sprintf('must be %s %s %s', $bound, $this->arguments[0] ?? '0', self::unit($value)));
    }

    /**
     * The size compared by `min` and `max`: string length, number value or array count.
     */
    private static function size(mixed $value): int|float|null
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_int($value), is_float($value) => $value,
            is_array($value) => count($value),
            default => null,
        };
    }

    private static function unit(mixed $value): string
    {
        return match (true) {
            is_string($value) => 'characters',
            is_array($value) => 'items',
            default => '',
        };
    }
}
