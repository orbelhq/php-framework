<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Events;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Jobs\Events\ListenedFields;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadBaked;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\Rival\WrapBread as RivalWrapBread;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WeighBreadInput;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\NewProject;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ListenedFieldsTest extends TestCase
{
    /** @param class-string $action */
    #[DoesNotPerformAssertions]
    #[TestWith([WrapBread::class], 'a parameter')]
    #[TestWith([WeighBread::class], 'an input')]
    #[TestWith([RivalWrapBread::class], 'no field at all')]
    public function testAcceptsAnActionThatFindsEachOfItsFields(string $action): void
    {
        ListenedFields::refuseUnknown(ActionMethod::of($action, 'run'), BreadBaked::class);
    }

    /**
     * @param class-string $action
     * @param class-string $event
     */
    #[TestWith([WeighBread::class, BreadSold::class, 'takes $weight, $flour, that ' . BreadSold::class], 'an input')]
    #[TestWith([WrapBread::class, BreadId::class, 'takes $breadId, that ' . BreadId::class], 'a parameter')]
    public function testRefusesAFieldThatTheEventDoesNotHave(string $action, string $event, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        ListenedFields::refuseUnknown(ActionMethod::of($action, 'run'), $event);
    }

    #[TestWith(['string $a, string $b, string $c'], 'three parameters')]
    #[TestWith(['string $a, string $b, ' . WeighBreadInput::class . ' $input'], 'two parameters and an input')]
    public function testRefusesMoreThanTwoFieldsOutsideOfAnInput(string $parameters): void
    {
        $root = NewProject::with('src/Shop/Application/action.php', <<<PHP
            <?php
            return new class
            {
                public function run(Orbel\Application\Caller \$caller, {$parameters}): void {}
            };
            PHP);
        $action = require "{$root}/src/Shop/Application/action.php";
        self::assertIsObject($action);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Put them all in one class whose name ends with Input (F35).');

        ListenedFields::refuseUnknown(ActionMethod::of($action::class, 'run'), BreadBaked::class);
    }
}
