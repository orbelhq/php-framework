<?php

declare(strict_types=1);

namespace Orbel\Config;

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
}
