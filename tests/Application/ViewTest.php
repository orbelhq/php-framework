<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\ViewFields;
use Orbel\Decimal\Decimal;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\BoxView;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use Orbel\Tests\Persistence\Warehouse\Delivery;
use Orbel\Tests\Persistence\Warehouse\DeliveryView;
use Orbel\Tests\Persistence\Warehouse\FloatRate;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Price;
use Orbel\Tests\Persistence\Warehouse\VersionTextView;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use TypeError;

final class ViewTest extends TestCase
{
    #[Before]
    public static function readTheViews(): void
    {
        ViewFields::readAtTheStart([
            CrateView::class, BoxView::class, DeliveryView::class, FloatRate::class, VersionTextView::class,
        ]);
    }

    public function testDoesNotTurnAFieldIntoAnotherType(): void
    {
        $this->expectException(TypeError::class);

        VersionTextView::of(self::crate());
    }

    public function testCopiesThePublicFieldsOfTheSameName(): void
    {
        $crate = self::crate();
        $view = CrateView::of($crate);

        self::assertEquals(
            [$crate->id, $crate->label, $crate->packedAt, 0],
            [$view->id, $view->label, $view->packedAt, $view->version],
        );
    }

    public function testShowsEachEntityOfAListWithItsOwnView(): void
    {
        $box = new Box(BoxId::new(), new Weight(new Decimal(3)), isFull: true);
        $crate = self::crate();
        $crate->pack([$box]);

        self::assertEquals([new BoxView($box->id, $box->weight)], CrateView::of($crate)->boxes);
    }

    public function testKeepsAListOfValuesAndAListThatIsAbsent(): void
    {
        $prices = [new Price(12, new Label('EUR'))];
        $view = DeliveryView::of(new Delivery($prices, null));

        self::assertSame([$prices, null], [$view->prices, $view->boxes]);
    }

    public function testRefusesWhatIsNotAnEntityInItsList(): void
    {
        $this->expectExceptionObject(new LogicException(BoxView::class . ' shows an entity, not a string (C12).'));

        DeliveryView::of(new Delivery([], ['Books']));
    }

    public function testRefusesAFieldThatTheAggregateDoesNotHave(): void
    {
        $this->expectExceptionObject(new LogicException(
            FloatRate::class . ' shows $rate, that ' . Crate::class . ' does not have as a public field (C12).',
        ));

        FloatRate::of(self::crate());
    }

    private static function crate(): Crate
    {
        return new Crate(CrateId::new(), new Label('Books'), new DateTimeImmutable('2026-12-28T10:00:00Z'));
    }
}
