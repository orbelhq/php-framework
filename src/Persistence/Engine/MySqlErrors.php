<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Failure;

/** @internal */
final class MySqlErrors
{
    /** On the server, then for this account. */
    private const array TOO_MANY_CONNECTIONS = [1040, 1203];

    public static function failure(SqlError $error): Failure
    {
        return match ($error->number) {
            1062 => Failure::Duplicate,
            1146 => Failure::MissingTable,
            1213 => Failure::Deadlock,
            1292, 1525, 3988 => Failure::WrongValue,
            1205, 3572 => Failure::LockTimeout,
            1053, 2002, 2003, 2006, 2013, 4031 => Failure::ConnectionLost,
            default => Failure::Other,
        };
    }

    public static function isTemporary(SqlError $error): bool
    {
        $isLost = self::failure($error) === Failure::ConnectionLost && !$error->isAboutEncryption();

        return $isLost || in_array($error->number, self::TOO_MANY_CONNECTIONS, true);
    }

    /** @return string empty when the error names no key */
    public static function key(SqlError $error): string
    {
        return preg_match("/ for key '(?:\w+\.)?(\w+)'\z/", $error->sentence, $found) === 1 ? $found[1] : '';
    }
}
