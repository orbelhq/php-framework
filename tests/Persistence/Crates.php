<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use DateTimeImmutable;
use Orbel\Decimal\Decimal;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Price;
use Orbel\Tests\Persistence\Warehouse\Weight;

final class Crates
{
    public static function fill(TestDatabase $base, int $first, int $end): void
    {
        for ($number = $first; $number < $end; ++$number) {
            self::add($base, sprintf('crate %04d', $number));
        }
    }

    public static function add(TestDatabase $base, string $label): void
    {
        $save = static fn() => $base->database->save('crates', self::new($label), searchable: ['label']);
        $base->transaction->run($save);
    }

    public static function new(
        string $label,
        DateTimeImmutable $packedAt = new DateTimeImmutable('2026-12-28T10:00:00Z'),
    ): Crate {
        $box = static fn(string $weight): Box => new Box(BoxId::new(), new Weight(new Decimal($weight)));
        $boxes = array_map($box, ['1', '2.5']);

        return new Crate(CrateId::new(), new Label($label), $packedAt, $boxes);
    }

    public static function labelled(string $label, Box ...$boxes): Crate
    {
        $packedAt = new DateTimeImmutable('2026-12-28T10:00:00.123+01:00');

        return new Crate(CrateId::new(), new Label($label), $packedAt, array_values($boxes));
    }

    public static function box(string $kilograms, ?Price $price = null): Box
    {
        return new Box(BoxId::new(), new Weight(new Decimal($kilograms)), $price);
    }

    public static function save(TestDatabase $base, Crate $crate): void
    {
        $base->transaction->run(static fn() => $base->database->save('crates', $crate, searchable: ['label']));
    }

    /** @param callable(Crate): void $work */
    public static function change(TestDatabase $base, CrateId $id, callable $work): void
    {
        $base->transaction->run(static function () use ($base, $id, $work): void {
            $crate = self::locked($base, $id);
            $work($crate);
            $base->database->save('crates', $crate, searchable: ['label']);
        });
    }

    public static function locked(TestDatabase $base, CrateId $id): Crate
    {
        return $base->database->get(Crate::class, 'FROM crates WHERE id = ?', $id);
    }

    public static function found(TestDatabase $base, CrateId $id): Crate
    {
        return $base->transaction->run(static fn(): Crate => self::locked($base, $id));
    }
}
