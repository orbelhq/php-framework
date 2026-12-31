<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;

/** The settings of the project, such as the address of a service that it calls. */
final readonly class Settings
{
    /**
     * @internal
     * @param array<string> $given
     */
    public function __construct(private array $given) {}

    /**
     * For a package, whose settings can be absent.
     *
     * @internal
     * @param array<string, string> $usual by name
     */
    public function withUsual(array $usual): self
    {
        return new self(array_filter($this->given, static fn(string $value): bool => $value !== '') + $usual);
    }

    /** Without it the project does not start. */
    public function text(string $name): string
    {
        $value = $this->given[$name] ?? '';

        return $value !== '' ? $value : throw new InvalidArgumentException(
            "{$name} is missing. This project asks for it: give it in an environment variable (P2).",
        );
    }

    /** Written in digits, both limits accepted. */
    public function integer(string $name, ?int $min = null, ?int $max = null): int
    {
        $value = $this->text($name);
        $number = (int) $value;

        return (string) $number === $value && self::isBetween($number, $min, $max)
            ? $number
            : throw self::refusal($name, self::wholeNumber($min, $max));
    }

    private static function isBetween(int $number, ?int $min, ?int $max): bool
    {
        return $number >= ($min ?? $number) && $number <= ($max ?? $number);
    }

    private static function wholeNumber(?int $min, ?int $max): string
    {
        return match (true) {
            $min !== null && $max !== null => "a whole number, from {$min} to {$max}, in digits",
            $min !== null => "a whole number, {$min} or more, in digits",
            $max !== null => "a whole number, {$max} or less, in digits",
            default => 'a whole number, in digits',
        };
    }

    /** `true` or `false`, and no other word. */
    public function boolean(string $name): bool
    {
        return match ($this->text($name)) {
            'true' => true,
            'false' => false,
            default => throw self::refusal($name, 'true or false'),
        };
    }

    /** Without what it received: perhaps a secret is on the wrong line. */
    private static function refusal(string $name, string $expected): InvalidArgumentException
    {
        return new InvalidArgumentException("{$name} is wrong. Write {$expected} (P2).");
    }

    /** @return array<string, string> never a value, which can be a secret */
    public function __debugInfo(): array
    {
        return ['given' => count($this->given) . ' settings'];
    }
}
