<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use Override;

final readonly class Email extends Text
{
    public const string EXAMPLE = 'ada@example.com';

    /** RFC 5321 limits a path to 256 characters, and two of them are the brackets around the address. */
    private const int LONGEST = 254;

    #[Override]
    protected static function check(string $value): void
    {
        $isEmail = strlen($value) <= self::LONGEST && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;

        Invalid::when(!$isEmail, 'invalid_email', 'An e-mail address is written as ' . self::EXAMPLE . '.');
    }
}
