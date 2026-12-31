<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;

/** @internal */
final readonly class SettingValues
{
    /** @param array<string> $given */
    public function __construct(public array $given) {}

    /** An empty text is the same as nothing. */
    public function text(SettingName $name, string $usual = ''): string
    {
        $value = $this->given[$name->value] ?? '';

        return $value === '' ? $usual : $value;
    }

    /** @param string $meaning what to give, for the person who forgot it */
    public function required(SettingName $name, string $meaning): string
    {
        $given = $this->text($name);

        return $given !== '' ? $given : throw new InvalidArgumentException(
            "{$name->value} is missing. Give {$meaning} in an environment variable (P2).",
        );
    }
}
