<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use DateTimeImmutable;
use LogicException;
use Orbel\Tests\Persistence\Warehouse\Crate;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use Orbel\Tests\Persistence\Warehouse\FloatRate;
use Orbel\Tests\Persistence\Warehouse\Label;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase
{
    public function testCopiesThePublicFieldsOfTheSameName(): void
    {
        $crate = self::crate();
        $view = CrateView::of($crate);

        self::assertEquals(
            [$crate->id, $crate->label, $crate->packedAt, 0],
            [$view->id, $view->label, $view->packedAt, $view->version],
        );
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
