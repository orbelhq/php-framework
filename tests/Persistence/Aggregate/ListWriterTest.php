<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Aggregate;

use DateTimeImmutable;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Tests\Persistence\Crates;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Price;
use Orbel\Tests\Persistence\Warehouse\Tariff;
use Orbel\Tests\Persistence\Warehouse\TariffId;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ListWriterTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesAnEntityThatAnotherTableNames(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second] = [Crates::box('1'), Crates::box('2', new Price(5, new Label('EUR')))];
        $id = self::packed($base, $first, $second);
        self::seal($base, $second);
        $heavier = new Box($second->id, new Weight(new Decimal('2.5')));

        self::pack($base, $id, $first, $heavier);

        self::assertEquals([$first, $heavier], Crates::found($base, $id)->boxes);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAddsRemovesAndMovesEntitiesTogether(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second, $third] = [Crates::box('1'), Crates::box('2'), Crates::box('3')];
        $id = self::packed($base, $first, $second, $third);
        self::seal($base, $third);
        $new = Crates::box('4', new Price(5, new Label('EUR')));

        self::pack($base, $id, $third, $new, $first);

        self::assertEquals([$third, $new, $first], Crates::found($base, $id)->boxes);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWritesNothingInAnEntityThatDidNotChange(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second] = [Crates::box('1'), Crates::box('2')];
        $id = self::packed($base, $first, $second);
        $base->prepare("UPDATE crate_boxes SET price_amount = 7, price_currency = 'EUR' WHERE position = 0");
        $changedByHand = new Box($first->id, $first->weight, new Price(7, new Label('EUR')));

        $base->transaction->run(static function () use ($base, $id, $changedByHand): void {
            $crate = Crates::locked($base, $id);
            $base->transaction->execute('UPDATE crate_boxes SET price_amount = 9 WHERE position = 0');
            $crate->pack([$changedByHand]);
            $base->database->save('crates', $crate, searchable: ['label']);
        });

        $amounts = array_map(static fn(Box $box): ?int => $box->price?->amount, Crates::found($base, $id)->boxes);
        self::assertSame([9], $amounts);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testMovesEachEntityOfALongList(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $boxes = array_map(static fn(int $number): Box => Crates::box((string) $number), range(1, 1_201));
        $id = self::packed($base, ...$boxes);

        self::pack($base, $id, ...array_reverse($boxes));

        self::assertEquals(array_reverse($boxes), Crates::found($base, $id)->boxes);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testChangesEachKindOfValue(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $box = Crates::box('1');
        $id = self::packed($base, $box);
        $sealedAt = new DateTimeImmutable('2026-12-29T10:00:00.123Z');
        $sealed = new Box($box->id, $box->weight, null, $sealedAt, true, CrateState::Closed);

        self::pack($base, $id, $sealed);
        $found = self::kinds($base, $id);
        self::pack($base, $id, $box);

        self::assertEquals([[$sealedAt, true, CrateState::Closed]], $found);
        self::assertEquals([[null, false, CrateState::Open]], self::kinds($base, $id));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAChangeOfALineThatIsGone(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        [$first, $second] = [Crates::box('1'), Crates::box('2')];
        $id = self::packed($base, $first, $second);

        $this->expectException(StaleObject::class);

        Crates::change($base, $id, static function (Crate $crate) use ($base, $first, $second): void {
            $base->transaction->execute('DELETE FROM crate_boxes WHERE id = ?', $first->id);
            $crate->pack([$second, $first]);
        });
    }

    public function testRefusesANewListWithTheSameEntityTwice(): void
    {
        $box = Crates::box('1');

        $this->expectExceptionObject(
            new LogicException('A list of crate_boxes holds the same identifier twice.'),
        );

        self::packed(TestDatabase::withCrates('sqlite:'), $box, $box);
    }

    public function testRefusesTheSameEntityTwice(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $box = Crates::box('1');
        $id = self::packed($base, $box);

        $this->expectExceptionObject(
            new LogicException('A list of crate_boxes holds the same identifier twice.'),
        );

        self::pack($base, $id, $box, $box);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReplacesAListOfValues(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $euros = static fn(int $amount): Price => new Price($amount, new Label('EUR'));
        $tariff = new Tariff(TariffId::new(), [$euros(1), $euros(1), $euros(2)]);
        $base->transaction->run(static fn() => $base->database->save('tariffs', $tariff));
        $find = static fn(): Tariff => $base->database->get(Tariff::class, 'FROM tariffs WHERE id = ?', $tariff->id);

        $base->transaction->run(static function () use ($base, $find, $euros): void {
            $found = $find();
            $found->replacePrices([$euros(2), $euros(2)]);
            $base->database->save('tariffs', $found);
        });

        self::assertEquals([$euros(2), $euros(2)], $base->transaction->run($find)->prices);
    }

    /** @return list<array{?DateTimeImmutable, bool, CrateState}> */
    private static function kinds(TestDatabase $base, CrateId $id): array
    {
        $kinds = static fn(Box $box): array => [$box->sealedAt, $box->isFull, $box->state];

        return array_map($kinds, Crates::found($base, $id)->boxes);
    }

    private static function packed(TestDatabase $base, Box ...$boxes): CrateId
    {
        $crate = Crates::labelled('Books', ...$boxes);
        Crates::save($base, $crate);

        return $crate->id;
    }

    private static function pack(TestDatabase $base, CrateId $id, Box ...$boxes): void
    {
        Crates::change($base, $id, static fn(Crate $crate) => $crate->pack(array_values($boxes)));
    }

    private static function seal(TestDatabase $base, Box $box): void
    {
        $base->transaction->run(static fn() => $base->transaction->execute(
            'INSERT INTO box_seals (box_id) VALUES (?)',
            $box->id,
        ));
    }
}
