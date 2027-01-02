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

        if ($name->isAddress()) {
            self::refuseASpace($name, $value);
        }

        return $value === '' ? $usual : $value;
    }

    /** What follows a space can be a secret, and the service would repeat it in its answer. */
    private static function refuseASpace(SettingName $name, string $address): void
    {
        // The name of a file can have one.
        $checked = str_starts_with($address, 'sqlite:') ? str_replace(' ', '', $address) : $address;

        if (preg_match('/[\p{Z}\p{C}]/u', $checked) !== 0) {
            throw new InvalidArgumentException(
                "{$name->value} holds a space or a character that nobody sees. Write one address alone, "
                . 'with %20 in place of a space (P2).',
            );
        }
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
