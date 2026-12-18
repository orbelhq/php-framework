<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;

/**
 * One parsed rule such as `max:80`. Each check returns an error message, or null when the value passes.
 */
final readonly class Rule
{
    private const NAMES = ['required', 'nullable', 'string', 'integer', 'numeric', 'boolean', 'array', 'email', 'min', 'max', 'in'];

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

    public function check(mixed $value): ?string
    {
        return match ($this->name) {
            'string' => is_string($value) ? null : 'must be a string',
            'integer' => is_int($value) ? null : 'must be an integer',
            'numeric' => is_int($value) || is_float($value) ? null : 'must be a number',
            'boolean' => is_bool($value) ? null : 'must be a boolean',
            'array' => is_array($value) ? null : 'must be an array',
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? null : 'must be a valid email address',
            'in' => in_array($value, $this->arguments, true) ? null : 'must be one of: ' . implode(', ', $this->arguments),
            'min', 'max' => $this->checkSize($value),
            default => null,
        };
    }

    private function checkSize(mixed $value): ?string
    {
        $limit = (float) ($this->arguments[0] ?? 0);
        $size = Size::of($value);

        if ($size === null) {
            return null;
        }

        $passes = $this->name === 'min' ? $size >= $limit : $size <= $limit;

        return $passes ? null : rtrim(sprintf('must be %s %s %s', $this->name === 'min' ? 'at least' : 'at most', $this->arguments[0] ?? '0', Size::unit($value)));
    }
}
