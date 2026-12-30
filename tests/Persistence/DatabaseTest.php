<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use LogicException;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Tests\Persistence\Warehouse\Alarm;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateLabelView;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Pallet;
use Orbel\Tests\Persistence\Warehouse\Price;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WeakReference;

final class DatabaseTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBringsBackAllThatItStored(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled(
            'Éclairs',
            Crates::box('1.25', new Price(12, new Label('EUR'))),
            Crates::box('-0.000001'),
        );
        Crates::save($base, $crate);

        $found = Crates::found($base, $crate->id);

        self::assertEquals(
            [$crate->id, $crate->label, $crate->packedAt, $crate->state],
            [$found->id, $found->label, $found->packedAt, $found->state],
        );
        self::assertEquals($crate->boxes, $found->boxes);
        $box = array_first($found->boxes);
        self::assertSame(
            ['1.25', 12, 'EUR'],
            [$box?->weight->kilograms->value, $box?->price?->amount, $box?->price?->currency->text],
        );
        self::assertNull($found->price);
        self::assertSame(1, $found->version());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAChangeAndCountsIt(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);

        Crates::change($base, $crate->id, static fn(Crate $one) => $one->close(new Price(5, new Label('XOF'))));
        $view = $base->reads()->get(CrateView::class, 'FROM crates WHERE id = ?', $crate->id);
        self::assertEquals([new Price(5, new Label('XOF')), 2], [$view->price, $view->version]);

        Crates::change($base, $crate->id, static fn(Crate $one) => $one->close(null));
        self::assertNull(Crates::found($base, $crate->id)->price);
        self::assertSame(CrateState::Closed, Crates::found($base, $crate->id)->state);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotCountAChangeThatChangesNothing(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);

        Crates::change($base, $crate->id, static fn(Crate $one) => $one->rename(new Label('Books')));

        self::assertSame(1, Crates::found($base, $crate->id)->version());
    }

    public function testRefusesToRemoveWhatItNeverStored(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is not stored, so it cannot be removed.');

        $base->transaction->run(static fn() => $base->database->remove('crates', Crates::labelled('Books')));
    }

    public function testRefusesAnAggregateWithoutAnIdentifier(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Pallet has a field $id, an identifier (C6).');

        $base->transaction->run(static fn() => $base->database->save('pallets', new Pallet('Books')));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testBringsBackAThingWithoutAList(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);

        $sql = 'SELECT id, label, price_currency AS currency FROM crates WHERE id = ?';
        $label = $base->reads()->get(CrateLabelView::class, $sql, $crate->id);

        self::assertSame(['Books', null], [$label->label->text, $label->currency]);
    }

    #[TestDox('Refuses to search $field, which is not one text')]
    #[TestWith(['weight'])]
    #[TestWith(['price'])]
    #[TestWith(['isFragile'])]
    public function testRefusesToSearchWhatIsNotOneText(string $field): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        $this->expectExceptionMessage(
            "searchable: ['{$field}'] names a field of " . Crate::class . ' that holds one text (D9).',
        );

        $save = static fn() => $base->database->save('crates', Crates::labelled('Books'), searchable: [$field]);
        $base->transaction->run($save);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAgainWhatTheDatabaseCancelled(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        $tries = 0;

        $base->transaction->run(static function () use ($base, $crate, &$tries): void {
            $base->database->save('crates', $crate, searchable: ['label']);

            if (++$tries < 3) {
                throw new DatabaseError(Failure::Deadlock, new SqlError('HY000', 'deadlock'), 'COMMIT');
            }
        });

        self::assertSame('Books', Crates::found($base, $crate->id)->label->text);
        self::assertSame(1, $crate->version());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAChangeAfterAnActionThatFailed(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);
        $crate->rename(new Label('Toys'));

        try {
            $base->transaction->run(static function () use ($base, $crate): void {
                $base->database->save('crates', $crate, searchable: ['label']);

                throw new RuntimeException('The action fails.');
            });
        } catch (RuntimeException) {
            Crates::save($base, $crate);
        }

        self::assertSame('Toys', Crates::found($base, $crate->id)->label->text);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStoresAgainWhatItRemoved(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $crate = Crates::labelled('Books');
        Crates::save($base, $crate);

        $base->transaction->run(static function () use ($base, $crate): void {
            $base->database->remove('crates', $crate);
            $base->database->save('crates', $crate, searchable: ['label']);
        });
        $crate->rename(new Label('Toys'));
        Crates::save($base, $crate);

        self::assertSame([2, 2], [$crate->version(), Crates::found($base, $crate->id)->version()]);
    }

    public function testRefusesAnEventThatNobodyWouldReceive(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $alarm = new Alarm('a1');
        $alarm->ring();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('records an event, and this version does not send them (P7).');

        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
    }

    public function testRefusesToLockWithoutItsLines(): void
    {
        $base = TestDatabase::withCrates('sqlite:')->prepare('DELETE FROM transaction_locks');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('so nothing is locked.');

        $base->transaction->run(static fn() => $base->database->lock('the only van'));
    }

    public function testKeepsNothingOfAnActionThatIsOver(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $crate = Crates::labelled('Books');
        $kept = WeakReference::create($crate);
        Crates::save($base, $crate);

        unset($crate);

        self::assertNull($kept->get());
    }

    public function testRefusesToChangeTwoThingsInOneAction(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('One action changes one thing');

        $base->transaction->run(static function () use ($base): void {
            $base->database->save('crates', Crates::labelled('Books'), searchable: ['label']);
            $base->database->save('crates', Crates::labelled('Toys'), searchable: ['label']);
        });
    }
}
