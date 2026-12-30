<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Listeners;
use Orbel\Jobs\SqlOutbox;
use Orbel\Observability\Log;
use Orbel\Observability\TraceContext;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadBaked;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SqlOutboxTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsOneJobForEachListener(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        self::add($base, 'breads b1', [
            new BreadBaked(new BreadId('b1'), 'épeautre', 800, [new BreadId('b2')]),
        ]);

        $jobs = self::jobs($base);

        self::assertSame(['WeighBread', 'WrapBread'], self::texts($jobs, 'action'));
        self::assertSame(['BreadBaked', 'BreadBaked'], self::texts($jobs, 'event'));
        self::assertSame(['Shipping', 'Shipping'], self::texts($jobs, 'domain'));
        self::assertSame(
            ['{"breadId":"b1","flour":"épeautre","weight":800,"sameBatch":["b2"]}'],
            array_values(array_unique(self::texts($jobs, 'payload'))),
        );
        self::assertCount(1, array_unique(self::texts($jobs, 'event_id')));
        self::assertCount(2, array_unique(self::texts($jobs, 'id')));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesARankToTheEventsOfEachAggregate(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $sold = new BreadSold(new BreadId('b1'));
        self::add($base, 'breads b1', [$sold, $sold]);
        self::add($base, 'breads b2', [$sold]);
        self::add($base, 'breads b1', [$sold]);

        $ranks = array_map(
            static fn(Row $job): string => "{$job->text('aggregate')}: {$job->integer('position')}",
            self::jobs($base),
        );

        self::assertSame(['breads b1: 1', 'breads b1: 2', 'breads b1: 3', 'breads b2: 1'], $ranks);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDelaysAJobThatHasNoOrder(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $listeners = Listeners::of(
            Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class)->after('24 hours')),
            [BreadSold::class],
        );
        $outbox = new SqlOutbox($base->transaction, $listeners);
        $base->transaction->run(static fn() => $outbox->add('breads b1', [new BreadSold(new BreadId('b1'))]));

        $job = self::onlyJob($base);
        $delay = $job->time('available_at')->getTimestamp() - $job->time('occurred_at')->getTimestamp();

        self::assertSame([true, 86_400], [$job->isEmpty('aggregate'), $delay]);
    }

    public function testKeepsNoOrderWhenTheListenerNeedsNone(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $listeners = Listeners::of(
            Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class)->anyOrder()),
            [BreadSold::class],
        );
        $outbox = new SqlOutbox($base->transaction, $listeners);
        $base->transaction->run(static fn() => $outbox->add('breads b1', [new BreadSold(new BreadId('b1'))]));

        $job = self::onlyJob($base);

        self::assertTrue($job->isEmpty('aggregate'));
        self::assertEquals($job->time('occurred_at'), $job->time('available_at'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsNoJobOfARefusedAction(string $server): void
    {
        $base = TestDatabase::empty($server);
        $site = new WitnessSite('jobs', $base);
        $order = json_decode($site->call('POST /v1/orders')->response->content);
        self::assertInstanceOf(stdClass::class, $order);
        self::assertIsString($order->id);
        $address = "POST /v1/orders/{$order->id}/notes";

        $kept = $site->call($address, '{"text":"first"}')->response->status;
        $refused = $site->call($address, '{"text":"second","isRefused":true}')->response->status;

        self::assertSame([204, 409], [$kept, $refused]);
        self::assertSame(
            ["{\"orderId\":\"{$order->id}\",\"text\":\"first\",\"position\":1}"],
            self::texts(self::jobs($base), 'payload'),
        );
    }

    public function testRemembersTheTraceOfTheRequest(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $trace = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';
        $sold = new BreadSold(new BreadId('b1'));

        Log::withContext(
            TraceContext::from($trace)->fields(),
            static fn() => self::add($base, 'breads b1', [$sold]),
        );

        self::assertStringContainsString('4bf92f3577b34da6a3ce929d0e0e4736', self::onlyJob($base)->text('trace'));
    }

    public function testAcceptsAnEventOf64KB(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        self::add($base, 'breads b1', [self::eventOf(64 * 1_024)]);

        self::assertSame(64 * 1_024, strlen(self::onlyJob($base)->text('payload')));
    }

    public function testRefusesABiggerEvent(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('BreadBaked holds more than 64 KB.');

        self::add(TestDatabase::withCrates('sqlite:'), 'breads b1', [self::eventOf(64 * 1_024 + 1)]);
    }

    private static function eventOf(int $bytes): BreadBaked
    {
        $around = strlen('{"breadId":"b1","flour":"","weight":800,"sameBatch":[]}');

        return new BreadBaked(new BreadId('b1'), str_repeat('a', $bytes - $around), 800);
    }

    /** @param non-empty-list<object> $events */
    private static function add(TestDatabase $base, string $aggregate, array $events): void
    {
        $listeners = Listeners::of(Declared::by(static function (): void {
            Listen::to('BreadBaked', WrapBread::class);
            Listen::to('BreadBaked', WeighBread::class);
            Listen::to('BreadSold', WrapBread::class);
        }), [BreadBaked::class, BreadSold::class]);
        $outbox = new SqlOutbox($base->transaction, $listeners);

        $base->transaction->run(static fn() => $outbox->add($aggregate, $events));
    }

    private static function onlyJob(TestDatabase $base): Row
    {
        $jobs = self::jobs($base);
        self::assertCount(1, array_unique(self::texts($jobs, 'event_id')));

        return $jobs[0] ?? self::fail('No job is kept.');
    }

    /** @return list<Row> */
    private static function jobs(TestDatabase $base): array
    {
        $sql = 'SELECT * FROM background_jobs ORDER BY aggregate, position, action';

        return $base->connection->rows(Statement::of($sql, []));
    }

    /**
     * @param list<Row> $jobs
     * @return list<string>
     */
    private static function texts(array $jobs, string $column): array
    {
        return array_map(static fn(Row $job): string => $job->text($column), $jobs);
    }
}
