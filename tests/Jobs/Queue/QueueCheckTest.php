<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use DateTimeImmutable;
use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\KnownJobs;
use Orbel\Jobs\Queue\QueueCheck;
use Orbel\Jobs\Queue\StoredJobs;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\ScheduledJobs;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class QueueCheckTest extends TestCase
{
    public function testNamesTheJobThatNobodyListensToAnyMore(): void
    {
        $workshop = self::workshopWithJobs(1);
        $id = $workshop->firstJob()->text('id');

        $this->expectExceptionObject(new LogicException(
            "SellBread does not listen to BreadSold any more, and its job {$id} is not done. "
            . 'Keep the previous version until its worker did the job: when the word jobs shows it set aside, '
            . "write jobs retry {$id} there first. Or give it up with: jobs discard {$id} (F25).",
        ));

        self::check($workshop->base, WrapBread::class);
    }

    public function testNamesTheJobThatTheActionCannotReadAnyMore(): void
    {
        $workshop = self::workshopWithJobs(501);
        $id = array_last($workshop->jobs())?->text('id') ?? '';
        $workshop->base->prepare("UPDATE background_jobs SET payload = '{}' WHERE id = '{$id}'");

        $this->expectExceptionObject(new LogicException(
            "SellBread cannot read its job {$id} any more: The action cannot read this event: breadId required. "
            . 'Keep the previous version until its worker did the job: when the word jobs shows it set aside, '
            . "write jobs retry {$id} there first. Or give it up with: jobs discard {$id} (F25).",
        ));

        self::check($workshop->base, SellBread::class);
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsTheJobsThatTheProgramCanDo(): void
    {
        self::check(self::workshopWithJobs(2)->base, SellBread::class);
    }

    #[DoesNotPerformAssertions]
    public function testAcceptsADatabaseWithoutTheTable(): void
    {
        self::check(TestDatabase::empty('sqlite:'), SellBread::class);
    }

    public function testRefusesToForgetTheJobOfASchedule(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', CountBread::class));
        $base->transaction->run(
            static fn() => new ScheduledJobs($base->transaction)->replace($schedule, new DateTimeImmutable()),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread does not have this schedule any more, and its job');

        self::check($base, SellBread::class);
    }

    public function testReadsTheJobsFiveHundredAtATime(): void
    {
        self::assertSame([2, 4], [self::questionsFor(10), self::questionsFor(1_000)]);
    }

    private static function questionsFor(int $jobs): int
    {
        $base = self::workshopWithJobs($jobs)->base;
        $source = new CountedSource($base->readSide);
        $known = KnownJobs::of(Declared::by(static fn(): Listen => Listen::to('BreadSold', SellBread::class)));

        new QueueCheck(new StoredJobs($source, $base->connection->engine), $known)->refuseLostJob();

        return $source->statements;
    }

    /** @param class-string $action the only one of the new version */
    private static function check(TestDatabase $base, string $action): void
    {
        $known = KnownJobs::of(Declared::by(static fn(): Listen => Listen::to('BreadSold', $action)));

        new QueueCheck(new StoredJobs($base->readSide, $base->connection->engine), $known)->refuseLostJob();
    }

    private static function workshopWithJobs(int $count): Workshop
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        array_map(static fn(int $number) => $workshop->record("b{$number}"), range(1, $count));

        return $workshop;
    }
}
