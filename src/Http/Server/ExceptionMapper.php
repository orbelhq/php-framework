<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Decimal\InvalidDecimal;
use Orbel\Domain\Error\Conflict;
use Orbel\Domain\Error\DomainError;
use Orbel\Domain\Error\Missing;
use Orbel\Files\FileNotFound;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Http\Message\Problem;
use Orbel\Lock\LockTaken;
use Orbel\Persistence\Connection\ReplicaUnavailable;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Redis\RedisUnavailable;
use Orbel\Security\ApiKeys\TooManyApiKeys;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Security\Limits\TooManyRequests;
use Orbel\Security\Session\RevocationUnfinished;
use Orbel\Security\Session\SessionsUnavailable;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Security\SignIn\SecondProofRefused;
use Orbel\Security\WeakPassword;
use Orbel\Security\WrongCredentials;
use Orbel\Validation\ErrorCode;
use Throwable;

/** @internal */
final class ExceptionMapper
{
    private const array LOST = [Failure::ConnectionLost, Failure::CommitUnknown];

    /** `null` when nobody expected this error. */
    public static function of(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof Problem => $error,
            $error instanceof DomainError => self::business($error),
            default => self::technical($error),
        };
    }

    /** The caller only has to wait, and somebody has to look at the database or at the service. */
    public static function isOutage(Throwable $error): bool
    {
        return $error instanceof ServiceUnavailable
            || $error instanceof FileStoreUnavailable
            || $error instanceof ReplicaUnavailable
            || ($error instanceof DatabaseError && in_array($error->failure, self::LOST, true));
    }

    private static function business(DomainError $error): Problem
    {
        $status = match (true) {
            $error instanceof Missing => 404,
            $error instanceof Conflict => 409,
            default => 422,
        };

        return new Problem($status, $error->errorCode(), $error->getMessage());
    }

    private static function technical(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof NotFound => new Problem(404, "{$error->thing}_not_found", $error->getMessage()),
            $error instanceof StaleObject => self::stale($error),
            $error instanceof DatabaseError && self::isBusy($error) => Problem::busy(),
            $error instanceof ServiceUnavailable => Problem::unavailable($error->retryAfter),
            $error instanceof FileStoreUnavailable => Problem::unavailable(FileStoreUnavailable::RETRY_AFTER),
            $error instanceof LockTaken, $error instanceof RedisUnavailable => Problem::busy(),
            self::isOutage($error) => Problem::busy(),
            default => self::ofAFolder($error),
        };
    }

    private static function ofAFolder(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof InvalidDecimal => new Problem(422, ErrorCode::of($error), $error->getMessage()),
            $error instanceof InvalidCursor => new Problem(422, 'invalid_cursor', $error->getMessage()),
            $error instanceof FileNotFound => new Problem(404, 'file_not_found', $error->getMessage()),
            $error instanceof TooManyApiKeys => new Problem(409, 'too_many_api_keys', $error->getMessage()),
            default => self::ofASignIn($error),
        };
    }

    private static function ofASignIn(Throwable $error): ?Problem
    {
        return match (true) {
            $error instanceof WeakPassword => new Problem(422, 'weak_password', $error->getMessage()),
            $error instanceof WrongCredentials => self::unauthorized('wrong_credentials', $error),
            $error instanceof SecondProofRefused => self::secondProof($error),
            $error instanceof TooManyRequests
                => Problem::tooMany('too_many_requests', $error->getMessage(), $error->secondsLeft),
            $error instanceof ConcurrencyLimitReached, $error instanceof RevocationUnfinished => Problem::busy(),
            $error instanceof SessionsUnavailable => Problem::unavailable(SessionsUnavailable::RETRY_AFTER),
            default => null,
        };
    }

    private static function unauthorized(string $code, Throwable $error): Problem
    {
        $asked = ['WWW-Authenticate' => 'Bearer'];

        return new Problem(401, $code, $error->getMessage(), headers: $asked);
    }

    private static function secondProof(SecondProofRefused $error): Problem
    {
        return match ($error->refusal) {
            SecondProofRefusal::SignInExpired,
            SecondProofRefusal::WrongCode => self::unauthorized($error->refusal->value, $error),
            SecondProofRefusal::EnrollmentRefused,
            SecondProofRefusal::WrongEnrollmentCode
                => new Problem(403, $error->refusal->value, $error->getMessage()),
        };
    }

    private static function stale(StaleObject $error): Problem
    {
        $status = $error->isAnnounced ? 412 : 409;

        return new Problem($status, 'conflict', 'It changed in the meantime. Read it again.');
    }

    private static function isBusy(DatabaseError $error): bool
    {
        return in_array($error->failure, [Failure::LockTimeout, Failure::Deadlock], true);
    }
}
