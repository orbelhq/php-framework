<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Orbel\Console\JobsCommand;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\JobDecisions;
use Orbel\Jobs\Queue\KnownJobs;
use Orbel\Jobs\Queue\StoredJobs;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\RequestedRuns;
use Orbel\Jobs\Scheduling\ScheduledJobs;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JobsCommandTest extends TestCase
{
    private const string WORDS = 'Write jobs, jobs retry <id>, jobs retry --all, '
        . 'jobs discard <id>, or jobs run <Action> (F11).';

    public function testSaysThatNoJobWaits(): void
    {
        self::assertSame(['No job waits.'], new WitnessSite('jobs', TestDatabase::empty('sqlite:'))->command('jobs'));
    }

    public function testShowsWhatWaitsAndWhatIsSetAside(): void
    {
        $workshop = self::workshopWithJobs(2);
        $id = $workshop->firstJob()->text('id');
        $workshop->base->prepare("UPDATE background_jobs SET available_at = NULL WHERE id = '{$id}'");

        self::assertSame([
            'SellBread after BreadSold: 1 waiting, 0 planned, 1 set aside',
            "  {$id}: breads b1, set aside",
        ], self::say($workshop, SellBread::class));
    }

    public function testNamesWhatAScheduleAsksFor(): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread'));
        $workshop->base->transaction->run(static function () use ($workshop, $schedule): void {
            new ScheduledJobs($workshop->base->transaction)->replace($schedule, new DateTimeImmutable());
            $workshop->queue()->add($schedule, Schedule::ITEM, [['breadId' => 'b1'], ['breadId' => 'b2']]);
        });

        $unknown = '0 planned, 0 set aside. Nobody does it in this version (F20)';
        $said = self::say($workshop, SellBread::class);

        self::assertSame("ThrowBread at its time: 1 waiting, {$unknown}", $said[0] ?? '');
        self::assertSame("ThrowBread for each item: 2 waiting, {$unknown}", $said[2] ?? '');
    }

    public function testShowsAJobThatNobodyDoesAnyMore(): void
    {
        $said = self::say(self::workshopWithJobs(1), WrapBread::class);

        self::assertSame(
            'SellBread after BreadSold: 1 waiting, 0 planned, 0 set aside. Nobody does it in this version (F20)',
            $said[0] ?? '',
        );
        self::assertStringContainsString(': breads b1, due at ', $said[1] ?? '');
    }

    public function testShowsAHundredJobsAtMost(): void
    {
        $said = self::say(self::workshopWithJobs(101), WrapBread::class);

        self::assertCount(102, $said);
        self::assertSame('  and others', array_last($said));
    }

    public function testTriesOneJobAgain(): void
    {
        $workshop = self::workshopWithJobs(1);
        $workshop->base->prepare('UPDATE background_jobs SET available_at = NULL, attempts = 1');
        $id = $workshop->firstJob()->text('id');

        self::assertSame(["The job {$id} is tried again."], self::say($workshop, SellBread::class, 'retry', $id));
        self::assertTrue($workshop->work());
    }

    public function testTriesAllTheJobsAgain(): void
    {
        $workshop = self::workshopWithJobs(2);
        $workshop->base->prepare('UPDATE background_jobs SET available_at = NULL, attempts = 1');

        self::assertSame(['Jobs tried again: 2'], self::say($workshop, SellBread::class, 'retry', '--all'));
    }

    public function testLeavesAloneTheJobsThatNobodyDoes(): void
    {
        $workshop = self::workshopWithJobs(1);
        $workshop->base->prepare('UPDATE background_jobs SET available_at = NULL, attempts = 1');

        self::assertSame(['Jobs tried again: 0'], self::say($workshop, WrapBread::class, 'retry', '--all'));
        $this->expectExceptionMessage('is SellBread after BreadSold. Nobody does it in this version (F20)');
        self::say($workshop, WrapBread::class, 'retry', $workshop->firstJob()->text('id'));
    }

    public function testStartsAScheduleBeforeItsTime(): void
    {
        $site = new WitnessSite('schedules', TestDatabase::empty('sqlite:'));

        self::assertSame(
            ['Jobs of ReadMeter that no longer wait for their time: 1'],
            $site->command('jobs', 'run', 'ReadMeter'),
        );
        self::assertSame(['ReadMeter at its time: 1 waiting, 0 planned, 0 set aside'], $site->command('jobs'));
    }

    public function testSaysThatNoJobWaitsForItsTime(): void
    {
        self::assertSame(
            ['No job of SellBread waits for its time. The word jobs shows the others (F11).'],
            self::say(self::workshopWithJobs(1), SellBread::class, 'run', 'SellBread'),
        );
    }

    #[TestWith(['retry', 'has not failed, or a worker does it now (F24).'])]
    #[TestWith(['discard', 'now. Look at it again in a moment (F11).'])]
    public function testLeavesAJobThatAWorkerDoes(string $word, string $sentence): void
    {
        $workshop = self::workshopWithJobs(1);
        $workshop->queue()->take($workshop->firstAction()->declared);

        $this->expectExceptionMessage($sentence);

        self::say($workshop, SellBread::class, $word, $workshop->firstJob()->text('id'));
    }

    /** `migrate` refuses, and gives the word that lets it go on. */
    public function testGivesAJobUpBeforeTheTablesAreUpToDate(): void
    {
        $database = TestDatabase::empty('sqlite:');
        $site = new WitnessSite('jobs', $database);
        $site->call('POST /v1/orders/' . self::orderOf($site) . '/notes', '{"text":"first"}');
        $database->prepare("DELETE FROM migrations WHERE name LIKE '%background_jobs%'");
        $database->prepare("UPDATE background_jobs SET payload = '{}', id = 'lost' WHERE action = 'CountNote'");

        try {
            $site->command('migrate');
            self::fail('It forgets a job.');
        } catch (LogicException $error) {
            self::assertStringContainsString('(F25)', $error->getMessage());
        }

        self::assertStringEndsWith('is given up.', $site->command('jobs', 'discard', 'lost')[0] ?? '');
    }

    private static function orderOf(WitnessSite $site): string
    {
        $order = json_decode($site->call('POST /v1/orders', '{}')->content);

        return is_object($order) && isset($order->id) && is_string($order->id) ? $order->id : '';
    }

    public function testGivesAJobUp(): void
    {
        $workshop = self::workshopWithJobs(1);
        $id = $workshop->firstJob()->text('id');

        self::assertSame(["The job {$id} is given up."], self::say($workshop, SellBread::class, 'discard', $id));
        self::assertSame([], $workshop->jobs());
    }

    /** @param list<string> $words */
    #[TestWith([['retry', 'b1'], 'There is no job "b1". The word jobs shows the ones that need you (F11).'])]
    #[TestWith([['discard', 'b1'], 'There is no job "b1". The word jobs shows the ones that need you (F11).'])]
    #[TestWith([['retry'], self::WORDS])]
    #[TestWith([['discard', 'b1', 'b2'], self::WORDS])]
    public function testSaysWhatToWriteInstead(array $words, string $sentence): void
    {
        $this->expectExceptionObject(new InvalidArgumentException($sentence));

        self::say(self::workshopWithJobs(1), SellBread::class, ...$words);
    }

    /**
     * @param class-string $action the only one that listens
     * @return list<string> what it says
     */
    private static function say(Workshop $workshop, string $action, string ...$words): array
    {
        $base = $workshop->base;
        $listeners = Declared::by(static fn(): Listen => Listen::to('BreadSold', $action)->after('24 hours'));
        $known = KnownJobs::of($listeners);
        $runs = new RequestedRuns($base->transaction, [], $listeners);
        $jobs = new StoredJobs($base->readSide, $base->connection->engine);
        $said = [];

        new JobsCommand($jobs, $known, new JobDecisions($base->transaction), $runs)
            ->run(array_values($words), static function (string $sentence) use (&$said): void {
                $said[] = $sentence;
            });

        return $said;
    }

    private static function workshopWithJobs(int $count): Workshop
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static function (): void {});
        array_map(static fn(int $number) => $workshop->record("b{$number}"), range(1, $count));

        return $workshop;
    }
}
