<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\JobMetrics;
use Orbel\Jobs\Listen;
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

    private static function text(TestDatabase $base): string
    {
        return new JobMetrics($base->readSide, $base->connection->engine)->text();
    }

    private static function age(TestDatabase $base): float
    {
        preg_match('/^orbel_events_oldest_pending_seconds (.+)$/m', self::text($base), $found);

        return (float) ($found[1] ?? -1);
    }
}
