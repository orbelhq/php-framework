<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Decimal\InvalidDecimal;
use Orbel\Files\FileStoreUnavailable;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Http\Server\ExceptionMapper;
use Orbel\Lock\LockTaken;
use Orbel\Persistence\Connection\ReplicaUnavailable;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Redis\RedisUnavailable;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Security\Limits\TooManyRequests;
use Orbel\Security\Session\RevocationUnfinished;
use Orbel\Security\SignIn\SecondProofRefusal;
use Orbel\Security\WeakPassword;
use Orbel\Security\WrongCredentials;
use Orbel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Tests\Domain\Parcels\ParcelLost;
use Orbel\Tests\Domain\Parcels\ParcelNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class ExceptionMapperTest extends TestCase
{
    #[DataProvider('refusals')]
    #[DataProvider('outages')]
    public function testGivesAStatusAndACodeToARefusal(Throwable $error, int $status, string $code): void
    {
        $problem = ExceptionMapper::of($error);

        self::assertSame([$status, $code], [$problem?->response()->status, $problem?->errorCode]);
    }

    /** @return iterable<string, array{Throwable, int, string}> */
    public static function refusals(): iterable
    {
        yield 'a missing thing' => [new ParcelNotFound(), 404, 'parcel_not_found'];
        yield 'a conflict' => [new ParcelLost(), 409, 'parcel_lost'];
        yield 'a wrong value' => [new CountryCodeInvalid(), 422, 'country_code_invalid'];
        yield 'a missing line' => [NotFound::of(ParcelLost::class), 404, 'parcel_lost_not_found'];
        yield 'a cursor of another list' => [new InvalidCursor(), 422, 'invalid_cursor'];
        yield 'a version that changed' => [new StaleObject('It has the version 2.', false), 409, 'conflict'];
        yield 'an old version' => [new StaleObject('It has the version 2.', true), 412, 'conflict'];
        yield 'a number that is too large' => [new InvalidDecimal(), 422, 'invalid_decimal'];
        yield 'a password that is too short' => [new WeakPassword(), 422, 'weak_password'];
        yield 'a wrong password' => [new WrongCredentials(), 401, 'wrong_credentials'];
        yield 'a sign in that is over' => [SecondProofRefusal::SignInExpired->error(), 401, 'sign_in_expired'];
        yield 'a wrong second proof' => [SecondProofRefusal::WrongCode->error(), 401, 'wrong_code'];
        yield 'a mailbox alone' => [SecondProofRefusal::EnrollmentRefused->error(), 403, 'mfa_enrollment_refused'];
        yield 'another code than the one of the team'
            => [SecondProofRefusal::WrongEnrollmentCode->error(), 403, 'wrong_enrollment_code'];
        yield 'an action asked too often' => [new TooManyRequests('Wait.', 60), 429, 'too_many_requests'];
        yield 'sessions that somebody ends now' => [new RevocationUnfinished(), 503, 'busy'];
        yield 'a work that another program does' => [LockTaken::byAnother('import'), 503, 'busy'];
        yield 'a Redis that does not answer' => [new RedisUnavailable(), 503, 'busy'];
        yield 'too many passwords at once' => [new ConcurrencyLimitReached(), 503, 'busy'];
    }

    /** @return iterable<string, array{Throwable, int, string}> */
    public static function outages(): iterable
    {
        yield 'a line that another request keeps' => [self::failed(Failure::LockTimeout), 503, 'busy'];
        yield 'a transaction that was cancelled' => [self::failed(Failure::Deadlock), 503, 'busy'];
        yield 'a database that does not answer' => [self::failed(Failure::ConnectionLost), 503, 'busy'];
        yield 'a transaction whose end is unknown' => [self::failed(Failure::CommitUnknown), 503, 'busy'];
        yield 'a copy that does not answer' => [new ReplicaUnavailable(), 503, 'busy'];
        yield 'a store of files that is down' => [new FileStoreUnavailable(''), 503, 'service_unavailable'];
        yield 'another service that did nothing' => [new ServiceUnavailable(''), 503, 'service_unavailable'];
    }

    public function testSaysWhenToTryAgain(): void
    {
        $problem = ExceptionMapper::of(self::failed(Failure::LockTimeout));

        self::assertSame('1', $problem?->response()->headers['Retry-After'] ?? '');
    }

    public function testSaysWhatWasAskedTooOften(): void
    {
        $problem = ExceptionMapper::of(new TooManyRequests('Too many codes were asked.', 60));

        self::assertStringContainsString('Too many codes were asked.', $problem?->response()->content ?? '');
    }

    public function testAsksToWaitLongerForAnotherService(): void
    {
        $problem = ExceptionMapper::of(new ServiceUnavailable(''));

        self::assertSame('30', $problem?->response()->headers['Retry-After'] ?? '');
    }

    public function testAsksToWaitAsLongForAStoreOfFiles(): void
    {
        $problem = ExceptionMapper::of(new FileStoreUnavailable(''));

        self::assertSame('30', $problem?->response()->headers['Retry-After'] ?? '');
    }

    public function testSaysHowLongAServiceIsNotCalled(): void
    {
        $problem = ExceptionMapper::of(new ServiceUnavailable('', retryAfter: 12));

        self::assertSame('12', $problem?->response()->headers['Retry-After'] ?? '');
    }

    public function testTellsNobodyThatAnotherServiceRefused(): void
    {
        self::assertNull(ExceptionMapper::of(new ServiceFailed('')));
    }

    public function testSaysHowToSignInAfterAWrongPassword(): void
    {
        $problem = ExceptionMapper::of(new WrongCredentials());

        self::assertSame('Bearer', $problem?->response()->headers['WWW-Authenticate'] ?? '');
    }

    public function testLeavesAnErrorThatNobodyExpected(): void
    {
        self::assertNull(ExceptionMapper::of(new RuntimeException('The disk is full.')));
    }

    private static function failed(Failure $failure): DatabaseError
    {
        return new DatabaseError($failure, new SqlError('HY000', 'It failed.'), 'SELECT 1', '');
    }
}
