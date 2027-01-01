<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use PHPUnit\Framework\TestCase;

final class FeatureGuardsTest extends TestCase
{
    public function testFindsAGuardByItsShortName(): void
    {
        self::assertInstanceOf(AnnOnly::class, Guards::of(AnnOnly::class)->named('AnnOnly'));
    }

    public function testFindsNothingForAnotherName(): void
    {
        self::assertNull(Guards::of(AnnOnly::class)->named('annonly'));
    }

    public function testDoesNotChooseBetweenTwoGuardsOfTheSameName(): void
    {
        self::assertNull(Guards::of(AnnOnly::class, AnnOnly::class)->named('AnnOnly'));
    }
}
