<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use Orbel\Number\Number;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Row;
use Orbel\Persistence\StaleObject;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class AggregateWriterTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAChangeOfAnOldVersion(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);
        Crates::change($base, $crate->id, static fn(Crate $one) => $one->close(null));

        try {
            $crates = $base->database;
            $save = static fn() => $crates->save('crates', Crates::locked($base, $crate->id), searchable: ['label']);
            $base->transaction->run($save, expected: 1);
            self::fail('The caller read version 1, and it is version 2.');
        } catch (StaleObject $refusal) {
            self::assertTrue($refusal->isAnnounced);
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAChangeWhenTheLineChangedInTheMeantime(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);
        $sql = 'UPDATE crates SET version = 7 WHERE id = ?';

        $this->expectException(StaleObject::class);

        Crates::change($base, $crate->id, static function (Crate $one) use ($base, $sql): void {
            $base->transaction->execute($sql, $one->id);
            $one->close(null);
        });
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAListLongerThanOneStatement(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $boxes = array_map(static fn(int $number): Box => Crates::box((string) $number), range(1, 7_000));
        $crate = Crates::labelled('Books', ...$boxes);

        Crates::save($base, $crate);

        $weight = static fn(Box $box): string => $box->weight->kilograms->value;
        self::assertSame(array_map($weight, $boxes), array_map($weight, Crates::found($base, $crate->id)->boxes));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesAListThatDidNotChange(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books', Crates::box('1'), Crates::box('2'));
        Crates::save($base, $crate);
        $base->prepare('UPDATE crate_boxes SET position = position + 10');

        Crates::change($base, $crate->id, static fn(Crate $one) => $one->rename(new Label('Toys')));

        $rows = $base->reads()->rows('SELECT position FROM crate_boxes ORDER BY position');
        self::assertSame([10, 11], array_map(static fn(Row $row): int => $row->integer('position'), $rows));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesOneThingInsideOfTheAggregate(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second] = [Crates::box('1'), Crates::box('2')];
        $crate = Crates::labelled('Books', $first, $second);
        Crates::save($base, $crate);
        $heavier = new Box($second->id, new Weight(new Number('2.5')));

        Crates::change($base, $crate->id, static fn(Crate $one) => $one->pack([$first, $heavier]));

        self::assertEquals([$first, $heavier], Crates::found($base, $crate->id)->boxes);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRemovesItWithWhatItHolds(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books', Crates::box('1'));
        Crates::save($base, $crate);

        $base->transaction->run(static fn() => $base->database->remove('crates', Crates::locked($base, $crate->id)));

        self::assertSame([], $base->reads()->rows('SELECT id FROM crate_boxes'));
        $this->expectExceptionObject(NotFound::of(Crate::class));
        Crates::found($base, $crate->id);
    }
}
