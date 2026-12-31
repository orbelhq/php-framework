<?php

declare(strict_types=1);

namespace Orbel\Tests\Package;

use Orbel\Clock\SystemClock;
use Orbel\Jobs\EventMetrics;
use Orbel\Jobs\Listeners;
use Orbel\Jobs\SqlOutbox;
use Orbel\Observability\Metrics;
use Orbel\Package\ProjectServices;
use Orbel\Package\Services;
use Orbel\Security\CallerCheck;
use Orbel\Security\Sessions;
use Orbel\Security\SqlCounter;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\SessionCounter;

final class LentServices
{
    /** @param ?object $own what the project wrote for every contract */
    public static function to(?object $own): Services
    {
        $database = TestDatabase::withCrates('sqlite:');
        $transaction = $database->transaction;
        $sessions = SessionCounter::on($database)->sessions;

        return new Services(
            $transaction,
            $transaction,
            new SqlOutbox($transaction, Listeners::of([], []), new EventMetrics(Metrics::ofTheProgram())),
            new SqlCounter($transaction),
            new CallerCheck(new SystemClock(), null),
            null,
            new ProjectServices(static fn(): Sessions => $sessions, static fn(): ?object => $own),
        );
    }
}
