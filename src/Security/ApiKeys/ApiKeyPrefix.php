<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use InvalidArgumentException;

/**
 * How the keys of a project begin, so that a scanner finds one that was published by mistake (J9).
 *
 * @internal
 */
final readonly class ApiKeyPrefix
{
    public const string PATTERN = '[a-z][a-z0-9]{1,19}';

    private function __construct(public string $value) {}

    public static function of(string $setting): self
    {
        return preg_match('/\A' . self::PATTERN . '\z/', $setting) === 1
            ? new self($setting)
            : throw new InvalidArgumentException(
                'A route accepts API keys, and API_KEY_PREFIX is missing or wrong. Give 2 to 20 lowercase letters or '
                . 'digits, first a letter, such as acme (J9).',
            );
    }
}
