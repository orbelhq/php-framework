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

    /** Without it the project does not start. */
    public function text(string $name): string
    {
        $value = $this->given[$name] ?? '';

        return $value !== '' ? $value : throw new InvalidArgumentException(
            "{$name} is missing. This project asks for it: give it in an environment variable (P2).",
        );
    }

    /** @return array<string, string> never a value, which can be a secret */
    public function __debugInfo(): array
    {
        return ['given' => count($this->given) . ' settings'];
    }
}
