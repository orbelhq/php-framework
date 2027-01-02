<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Failure;

/** @internal */
final class PostgreSqlErrors
{
    private const string NOT_READY = '/starting up|shutting down|recovery mode|not yet accepting|too many'
        . '|slots are|terminating connection/';

    public static function failure(SqlError $error): Failure
    {
        return match ($error->state) {
            '23505' => Failure::Duplicate,
            '42P01' => Failure::MissingTable,
            '40001', '40P01' => Failure::Deadlock,
            '22003', '22007', '22008', '22009', '22023', '22P02' => Failure::WrongValue,
            '55P03' => Failure::LockTimeout,
            '08006', '08003', '08001', '57P01', '57P02', '57P03', '25P03' => Failure::ConnectionLost,
            default => Failure::Other,
        };
    }

    /** `FATAL` begins what the server itself says, and PHP does not give the state of a connection that failed. */
    public static function isTemporary(SqlError $error): bool
    {
        $isAnswer = str_contains($error->sentence, 'FATAL:') && preg_match(self::NOT_READY, $error->sentence) !== 1;

        return self::failure($error) === Failure::ConnectionLost && !$isAnswer && !$error->isAboutEncryption();
    }
}
