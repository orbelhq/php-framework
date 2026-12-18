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
        $positional = [];
        $options = [];

        foreach ($argv as $argument) {
            if (!str_starts_with($argument, '--')) {
                $positional[] = $argument;

                continue;
            }

            [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, true);
            $options[$name] = $value;
        }

        return new self($positional, $options);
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
