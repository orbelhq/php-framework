<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\UserId;
use Orbel\Kernel\Tests\Primitives\Parcels\ParcelId;
use PHPUnit\Framework\TestCase;

final class IdentifierTest extends TestCase
{
    public function testKeepsItsOwnType(): void
    {
        self::assertSame(ParcelId::class, ParcelId::new()::class);
        self::assertSame(UserId::class, UserId::new()::class);
    }

    public function testKeepsTheValueThatItReceives(): void
    {
        self::assertSame('system', new UserId('system')->value);
    }

    public function testNewOneIsAUuidVersion7(): void
    {
        $form = '/\A[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

        foreach (self::values(1_000) as $value) {
            self::assertMatchesRegularExpression($form, $value);
        }
    }

    public function testNewOneStartsWithTheTimeOfItsCreation(): void
    {
        $before = self::milliseconds();
        $time = hexdec(substr(str_replace('-', '', ParcelId::new()->value), 0, 12));

        self::assertGreaterThanOrEqual($before, $time);
        self::assertLessThanOrEqual(self::milliseconds(), $time);
    }

    public function testNewOneIsNeverTheSame(): void
    {
        self::assertCount(10_000, array_unique(self::values(10_000)));
    }

    /** @return list<string> */
    private static function values(int $count): array
    {
        return array_map(static fn(): string => ParcelId::new()->value, range(1, $count));
    }

    private static function milliseconds(): int
    {
        return (int) (microtime(true) * 1_000);
    }
}
