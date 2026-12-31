<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package;

use Orbel\Clock\SystemClock;
use Orbel\Composition\Package\ProjectServices;
use Orbel\Composition\Package\Services;
use Orbel\Jobs\Events\EventMetrics;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Events\SqlOutbox;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Security\CallerCheck;
use Orbel\Security\Limits\SqlCounter;
use Orbel\Security\Sessions;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\Session\SessionCounter;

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
