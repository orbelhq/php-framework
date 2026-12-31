<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Transaction;

use Closure;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Transaction\Retry;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RetryTest extends TestCase
{
    #[TestWith([Failure::Deadlock, 3], 'the failure that it waits for')]
    #[TestWith([Failure::Duplicate, 1], 'another one')]
    public function testStartsAgainOnlyAfterItsFailure(Failure $failure, int $expected): void
    {
        $tries = 0;
        $work = static function () use (&$tries, $failure): never {
            ++$tries;

            throw new DatabaseError($failure, new SqlError('HY000', 'refused'), 'INSERT');
        };

        $last = self::lastFailureOf($work);

        self::assertSame([$failure, $expected], [$last, $tries]);
    }

    /** @param Closure(): mixed $work */
    private static function lastFailureOf(Closure $work): ?Failure
    {
        try {
            new Retry(Failure::Deadlock, 3, 10)->run($work);
        } catch (DatabaseError $error) {
            return $error->failure;
        }

        return null;
    }
}
