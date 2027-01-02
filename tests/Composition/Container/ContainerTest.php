<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Container;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Composition\Container\Container;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Decimal\Decimal;
use Orbel\Security\Session\ListSessions;
use Orbel\Security\Session\SessionList;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\RemoveParcel;
use Witness\Parcels\Application\WeighParcel;
use Witness\Parcels\Application\WeighParcelInput;
use Witness\Parcels\Domain\Errors\ParcelLineEmpty;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;
use Workshop\Tools\Application\Basket;
use Workshop\Tools\Application\Bench;
use Workshop\Tools\Application\Carpenter;
use Workshop\Tools\Application\CordlessDrill;
use Workshop\Tools\Application\Counter;
use Workshop\Tools\Application\Hammer;
use Workshop\Tools\Application\HandSaw;
use Workshop\Tools\Application\Joiner;
use Workshop\Tools\Application\Ruler;
use Workshop\Tools\Application\Scale;
use Workshop\Tools\Application\Screwdriver;
use Workshop\Tools\Application\Shelf;
use Workshop\Tools\Application\ToolBox;

final class ContainerTest extends TestCase
{
    /** @param class-string $class */
    #[TestWith([ParcelId::class, 'asks for $value. A constructor only receives classes'], 'a text')]
    #[TestWith([WeighParcelInput::class, 'would keep $grams from one request to the next.'], 'a class that changes')]
    #[TestWith([DateTimeImmutable::class, 'cannot be built for a constructor'], 'a class of PHP')]
    #[TestWith([Decimal::class, 'cannot be built for a constructor'], 'a class of the core')]
    public function testRefusesAClassThatCannotLiveAsLongAsTheServer(string $class, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new Container(new ProjectFolder(__DIR__), [])->get($class);
    }

    /** @param class-string $class */
    #[TestWith([WeighParcelInput::class], 'a property that changes')]
    #[TestWith([CordlessDrill::class], 'a static variable')]
    public function testSaysWhereToCreateTheClassOfALibrary(string $class): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the class of a library: create it in the constructor of a class of Infrastruct');

        new Container(new ProjectFolder(__DIR__), [])->get($class);
    }

    /** @param class-string $class */
    #[TestWith([CordlessDrill::class, 'Drill::count() would keep $drills'], 'a private method of a parent')]
    #[TestWith([HandSaw::class, 'Saw::__construct() would keep $saws'], 'a method of a parent that its child replaces')]
    #[TestWith([ToolBox::class, 'ToolBox::$tools holds an object of ArrayObject'], 'a collection')]
    #[TestWith([Basket::class, 'Basket extends a class of PHP that can change'], 'a class that is a collection')]
    #[TestWith([Scale::class, 'Scale::$weight::get() would keep $weighings'], 'a property that is calculated')]
    #[TestWith([Shelf::class, 'the next. Make its class readonly'], 'an object that changes')]
    #[TestWith([Bench::class, 'the next. Use a variable that is not static'], 'an object with a static variable')]
    public function testRefusesAnObjectThatRemembersARequest(string $class, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        self::workshop()->get($class);
    }

    public function testAcceptsAPropertyThatIsCalculated(): void
    {
        $ruler = self::workshop()->get(Ruler::class);

        self::assertSame('UTC', $ruler instanceof Ruler ? $ruler->unit : '');
    }

    public function testGivesAnObjectOfATestThatChanges(): void
    {
        $counter = new Counter();
        $container = new Container(new ProjectFolder(__DIR__ . '/Workshop'), [Hammer::class => $counter]);
        $carpenter = $container->get(Carpenter::class);

        self::assertSame($counter, $carpenter instanceof Carpenter ? $carpenter->hammer : null);
    }

    public function testGivesAnActionItsOwnObject(): void
    {
        $asked = [];
        $container = new Container(new ProjectFolder(__DIR__ . '/Workshop'), [], [
            Hammer::class => static function (string $receiver, Closure $build) use (&$asked): Counter {
                $asked[] = [$receiver, $build(Ruler::class)::class];

                return new Counter();
            },
        ]);

        $action = $container->get(Carpenter::class);
        $caller = new Caller(new DateTimeImmutable());

        self::assertSame(Counter::class, $action instanceof Carpenter ? $action->run($caller) : '');
        self::assertSame([[Carpenter::class, Ruler::class]], $asked);
    }

    public function testRefusesToGiveItToAClassThatAnActionReceives(): void
    {
        $own = [Hammer::class => static fn(): Counter => new Counter()];
        $container = new Container(new ProjectFolder(__DIR__ . '/Workshop'), [], $own);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Hammer, that only an action receives.');

        $container->get(Joiner::class)->carpenter ?? null;
    }

    #[TestWith(['Plane', ''], 'a class without the method run')]
    #[TestWith(['Lathe', 'public function run(string $wood): void {}'], 'a method run without the caller')]
    public function testRefusesToGiveItToAClassThatIsNotAnAction(string $name, string $method): void
    {
        $own = [Hammer::class => static fn(): Counter => new Counter()];
        $container = new Container(new ProjectFolder(__DIR__ . '/Workshop'), [], $own);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Hammer, that only an action receives.');

        $container->get(self::classAsking($name, Hammer::class, $method));
    }

    public function testRefusesToGiveAnActionOfTheCore(): void
    {
        $list = new ListSessions(self::createStub(SessionList::class));
        $container = new Container(new ProjectFolder(__DIR__ . '/Workshop'), [], inner: [ListSessions::class => $list]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Spy asks for Orbel\Security\Session\ListSessions, that the core keeps');

        $container->get(self::classAsking('Spy', ListSessions::class));
    }

    public function testNamesTheClassThatPhpDoesNotFind(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Printer asks for $asked. PHP does not find Shop\Inc (I2).');

        self::workshop()->get(self::classAsking('Printer', 'Shop\Inc'));
    }

    public function testBuildsOneObjectForAllThatNeedIt(): void
    {
        $container = self::container(self::createStub(ParcelRepository::class));

        self::assertSame($container->get(WeighParcel::class), $container->get(WeighParcel::class));
    }

    public function testBuildsOneObjectForTwoContracts(): void
    {
        $container = self::workshop();

        self::assertSame($container->get(Hammer::class), $container->get(Screwdriver::class));
    }

    public function testGivesTheContractThatATestReplaces(): void
    {
        $parcels = $this->createMock(ParcelRepository::class);
        $parcels->expects($this->once())->method('get')->willThrowException(new ParcelLineEmpty());
        $action = self::container($parcels)->get(RemoveParcel::class);

        $this->expectException(ParcelLineEmpty::class);

        self::remove($action);
    }

    /** @return class-string */
    private static function classAsking(string $name, string $asked, string $method = ''): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'orbel');
        $constructor = "public function __construct({$asked} \$asked) {}";
        file_put_contents($file, "<?php class {$name} { {$constructor} {$method} } return {$name}::class;");
        $class = require $file;
        unlink($file);

        return is_string($class) && class_exists($class) ? $class : self::fail();
    }

    private static function remove(object $action): void
    {
        self::assertInstanceOf(RemoveParcel::class, $action);
        $action->run(new Caller(new DateTimeImmutable()), ParcelId::new());
    }

    private static function workshop(): Container
    {
        return new Container(new ProjectFolder(__DIR__ . '/Workshop'), []);
    }

    private static function container(ParcelRepository $parcels): Container
    {
        return new Container(new ProjectFolder(__DIR__ . '/../../Witness'), [ParcelRepository::class => $parcels]);
    }
}
