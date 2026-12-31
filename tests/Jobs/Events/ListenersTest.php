<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Events;

use LogicException;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Listen;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadBaked;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\Rival\Domain\Events\BreadSold as RivalBreadSold;
use Orbel\Tests\Jobs\Bakery\Rival\WrapBread as RivalWrapBread;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ListenersTest extends TestCase
{
    public function testGivesTheListenersOfAnEvent(): void
    {
        $listeners = Listeners::of(Declared::by(static function (): void {
            Listen::to('BreadBaked', WrapBread::class);
            Listen::to('BreadBaked', WeighBread::class);
            Listen::to('BreadSold', WrapBread::class);
        }), [BreadBaked::class, BreadSold::class]);

        $names = array_column($listeners->to(new BreadBaked(BreadId::new(), 'rye', 800)), 'name');

        self::assertSame(['WrapBread', 'WeighBread'], $names);
        self::assertSame(['WrapBread'], array_column($listeners->to(new BreadSold(BreadId::new())), 'name'));
    }

    public function testNamesTheEventsOfTheProject(): void
    {
        $declared = Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class));

        self::assertSame(['BreadSold'], Listeners::of($declared, [BreadSold::class])->events());
    }

    public function testRefusesAnEventThatNoDomainHas(): void
    {
        $this->expectRefusal('WrapBread listens to BreadBurnt, that no domain has in Domain/Events (F3).');

        Listeners::of(Declared::by(static fn(): Listen => Listen::to('BreadBurnt', WrapBread::class)), []);
    }

    public function testRefusesTwoEventsOfTheSameName(): void
    {
        $this->expectRefusal(BreadSold::class . ' and ' . RivalBreadSold::class . ' have the same name.');

        Listeners::of([], [BreadSold::class, RivalBreadSold::class]);
    }

    public function testRefusesAnEventThatNobodyListensTo(): void
    {
        $this->expectRefusal('Nobody listens to ' . BreadSold::class);

        Listeners::of([], [BreadSold::class]);
    }

    public function testLeavesTheEventsOfTheCoreToWhoWantsThem(): void
    {
        $listeners = Listeners::of([], [], [BreadSold::class]);

        self::assertSame([], $listeners->to(new BreadSold(BreadId::new())));
    }

    public function testGivesTheListenersOfAnEventOfTheCore(): void
    {
        $declared = Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class));

        $listeners = Listeners::of($declared, [], [BreadSold::class]);

        self::assertSame(['WrapBread'], array_column($listeners->to(new BreadSold(BreadId::new())), 'name'));
    }

    public function testRefusesTheSameActionTwiceOnTheSameEvent(): void
    {
        $this->expectRefusal('WrapBread listens twice to BreadSold. Keep one (F32).');

        Listeners::of(Declared::by(static function (): void {
            Listen::to('BreadSold', WrapBread::class);
            Listen::to('BreadSold', WrapBread::class)->after('1 hour');
        }), [BreadSold::class]);
    }

    public function testRefusesTwoActionsOfTheSameName(): void
    {
        $this->expectRefusal(WrapBread::class . ' and ' . RivalWrapBread::class . ' have the same name.');

        Listeners::of(Declared::by(static function (): void {
            Listen::to('BreadBaked', WrapBread::class);
            Listen::to('BreadSold', RivalWrapBread::class);
        }), [BreadBaked::class, BreadSold::class]);
    }

    public function testRefusesAnEventThatIsNotInItsFolder(): void
    {
        $this->expectRefusal('stdClass is not in the folder Domain/Events of a domain');

        Listeners::of([], [])->to(new stdClass());
    }

    private function expectRefusal(string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);
    }
}
