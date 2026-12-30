<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use Orbel\Application\ViewFields;
use Orbel\Domain\UnknownClass;
use Orbel\Tests\Persistence\Warehouse\BoxView;
use Orbel\Tests\Persistence\Warehouse\CrateView;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class ViewFieldsTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testKnowsAViewInATestThatStartsNothing(): void
    {
        self::assertSame(['id' => null, 'weight' => null], ViewFields::of(BoxView::class));
    }

    #[RunInSeparateProcess]
    public function testRefusesAViewThatTheStartDidNotRead(): void
    {
        ViewFields::readAtTheStart([BoxView::class]);

        $this->expectException(UnknownClass::class);

        ViewFields::of(CrateView::class);
    }
}
