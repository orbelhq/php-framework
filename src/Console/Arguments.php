<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * Parsed command line: positional arguments and `--option` / `--option=value` flags.
 */
final readonly class Arguments
{
    /**
     * @param list<string> $positional
     * @param array<array-key, string|true> $options
     */
    public function __construct(public array $positional = [], public array $options = []) {}

    /**
     * @param list<string> $argv arguments after the command name
     */
    public static function parse(array $argv): self
    {
        $options = array_filter($argv, static fn(string $argument): bool => str_starts_with($argument, '--'));
        $positional = array_values(array_diff_key($argv, $options));

        return new self($positional, array_replace([], ...array_map(self::option(...), $options)));
    }

    /**
     * `--name=value` as `[name => value]`, `--name` as `[name => true]`.
     *
     * @return array<array-key, string|true>
     */
    private static function option(string $argument): array
    {
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, true);

        return [$name => $value];
    }

    public function has(string $option): bool
    {
        return array_key_exists($option, $this->options);
    }

    public function json(): bool
    {
        return $this->has('json');
    }

    public function first(): ?string
    {
        return $this->positional[0] ?? null;
    }
}
