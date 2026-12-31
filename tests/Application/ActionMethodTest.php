<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\BookView;
use Orbel\Tests\Routing\Library\LoanView;
use Orbel\Tests\Routing\Library\Mistakes;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionMethodTest extends TestCase
{
    /** @param class-string $action */
    #[TestWith(['Shop\CloseShop', 'PHP does not find the class Shop\CloseShop.'], 'a class that is not there')]
    #[TestWith([BookQueries::class, 'BookQueries has no method run() (E1).'], 'a method that is not there')]
    public function testSaysWhatIsMissing(string $action, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        ActionMethod::of($action, 'run');
    }

    public function testNamesEachViewThatItCanGive(): void
    {
        self::assertSame(
            [BookView::class, LoanView::class],
            ActionMethod::of(Mistakes::class, 'bookOrLoan')->views(),
        );
    }
}
