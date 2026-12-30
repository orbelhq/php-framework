<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\JobDecisions;
use Orbel\Jobs\JobMetrics;
use Orbel\Jobs\Listen;
use Orbel\Jobs\NextAttempt;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class JobMetricsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysThatNothingWaits(string $server): void
    {
        self::assertSame(<<<'TEXT'
            # TYPE orbel_events_pending gauge
            orbel_events_pending 0
            # TYPE orbel_events_oldest_pending_seconds gauge
            orbel_events_oldest_pending_seconds 0
            # TYPE orbel_events_dead gauge
            orbel_events_dead 0
            # TYPE events_blocked_seconds gauge
            events_blocked_seconds 0

            TEXT, self::text(TestDatabase::withCrates($server)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsFromTheMomentWhenAJobWasDue(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        usleep(300_000);
        $workshop->record('b2');

        self::assertStringContainsString("orbel_events_pending 2\n", self::text($workshop->base));
        self::assertEqualsWithDelta(0.3, self::age($workshop->base), 0.25);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsFromTheFirstAttemptOfAJobThatFails(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->take();
        usleep(300_000);

        self::assertStringContainsString("orbel_events_pending 1\n", self::text($workshop->base));
        self::assertEqualsWithDelta(0.3, self::age($workshop->base), 0.25);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotCountAJobThatIsDueLater(string $server): void
    {
        $workshop = Workshop::sellingWith(
            TestDatabase::withCrates($server),
            static fn(Listen $listener): Listen => $listener->after('24 hours'),
            static function (): void {},
        );
        $workshop->record('b1');

        self::assertStringContainsString("orbel_events_pending 0\n", self::text($workshop->base));
        self::assertSame(0.0, self::age($workshop->base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsApartTheJobsThatAreSetAside(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->base->prepare('UPDATE background_jobs SET available_at = NULL, attempts = 16');

        $text = self::text($workshop->base);

        self::assertStringContainsString("orbel_events_pending 0\n", $text);
        self::assertStringContainsString("orbel_events_dead 1\n", $text);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsTheBlockedTimeFromTheJobThatCameAfterTheFailure(string $server): void
    {
        $workshop = self::workshopWithAFailedJob($server);
        self::happened($workshop, 'first_attempt_at', 3);
        $workshop->record('b1');
        self::happened($workshop, 'occurred_at', 2);

        self::assertEqualsWithDelta(7_200, self::blockedTime($workshop->base), 60);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsTheBlockedTimeFromTheFailureWhenTheNextJobsWereThereBefore(string $server): void
    {
        $workshop = self::workshopWithAFailedJob($server);
        $workshop->record('b1');
        self::happened($workshop, 'occurred_at', 3);
        self::happened($workshop, 'first_attempt_at', 2);

        self::assertEqualsWithDelta(7_200, self::blockedTime($workshop->base), 60);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsTheBlockedTimeOfAJobThatWillBeTriedAgain(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->record('b1');
        $workshop->queue()->giveBack($workshop->take(), NextAttempt::afterAFailure(60_000));
        self::happened($workshop, 'occurred_at', 2);
        self::happened($workshop, 'first_attempt_at', 1);

        self::assertEqualsWithDelta(3_600, self::blockedTime($workshop->base), 60);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotCallBlockedAJobBehindOneThatIsPostponedWithoutAFailure(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->record('b1');
        $workshop->queue()->giveBack($workshop->take(), NextAttempt::postponed(60_000));

        self::assertSame(0.0, self::blockedTime($workshop->base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBlocksNothingInAnotherDomain(string $server): void
    {
        $workshop = self::workshopWithAFailedJob($server);
        $workshop->record('b1');
        $workshop->base->prepare("UPDATE background_jobs SET domain = 'Other' WHERE failures = 0");

        self::assertSame(0.0, self::blockedTime($workshop->base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBlocksNothingWhenNoJobFollowsTheOneThatFailed(string $server): void
    {
        $workshop = self::workshopWithAFailedJob($server);
        $workshop->record('b2');

        self::assertSame(0.0, self::blockedTime($workshop->base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotCallBlockedAJobThatWaitsForItsTurn(string $server): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->record('b1');
        $workshop->take();

        self::assertSame(0.0, self::blockedTime($workshop->base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetsTheBlockedTimeOnceAPersonAsksForAnotherAttempt(string $server): void
    {
        $workshop = self::workshopWithAFailedJob($server);
        $workshop->record('b1');
        $id = $workshop->firstJob()->text('id');

        new JobDecisions($workshop->base->transaction)->retry($id);

        self::assertSame(0.0, self::blockedTime($workshop->base));
    }

    private static function happened(Workshop $workshop, string $column, int $hours): void
    {
        $time = $workshop->base->hoursAgo($hours);
        $workshop->base->prepare("UPDATE background_jobs SET {$column} = '{$time}' WHERE {$column} IS NOT NULL");
    }

    private static function workshopWithAFailedJob(string $server): Workshop
    {
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static function (): void {});
        $workshop->record('b1');
        $workshop->queue()->giveBack($workshop->take(), NextAttempt::setAside());

        return $workshop;
    }

    private static function text(TestDatabase $base): string
    {
        return new JobMetrics($base->readSide, $base->connection->engine)->text();
    }

    private static function age(TestDatabase $base): float
    {
        return self::seconds('orbel_events_oldest_pending_seconds', $base);
    }

    private static function blockedTime(TestDatabase $base): float
    {
        return self::seconds('events_blocked_seconds', $base);
    }

    private static function seconds(string $name, TestDatabase $base): float
    {
        preg_match("/^{$name} (.+)$/m", self::text($base), $found);

        return (float) ($found[1] ?? -1);
    }
}
