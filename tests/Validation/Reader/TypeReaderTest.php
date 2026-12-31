<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Reader;

use LogicException;
use Orbel\Application\PageRequest;
use Orbel\Tests\Domain\Parcels\Parcel;
use Orbel\Tests\Validation\Visits\Circular;
use Orbel\Tests\Validation\Visits\ComputedInput;
use Orbel\Tests\Validation\Visits\Endless;
use Orbel\Tests\Validation\Visits\FloatPrice;
use Orbel\Tests\Validation\Visits\ForgottenDefault;
use Orbel\Tests\Validation\Visits\InterfaceList;
use Orbel\Tests\Validation\Visits\InternalClass;
use Orbel\Tests\Validation\Visits\UnlistedNames;
use Orbel\Tests\Validation\Visits\UselessLimit;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\TypeReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TypeReaderTest extends TestCase
{
    /** @param class-string $class */
    #[DataProvider('wrongClasses')]
    public function testRefusesAWrongClassAtTheStart(string $class, string $place, string $rule): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/^' . preg_quote($class . $place, '/') . ' .+\(' . $rule . '\)\.$/');

        new TypeReader()->object($class);
    }

    /** @return iterable<string, array{class-string, string, string}> */
    public static function wrongClasses(): iterable
    {
        yield 'a float' => [FloatPrice::class, '::$price', 'C25'];
        yield 'a list of nobody knows what' => [UnlistedNames::class, '::$names', 'E6'];
        yield 'a missing default' => [ForgottenDefault::class, '::$note', 'E7'];
        yield 'a class that holds itself' => [Circular::class, '', 'E6'];
        yield 'a value that holds itself' => [Endless::class, '', 'E6'];
        yield 'a class of PHP' => [InternalClass::class, '::$startsAt', 'E6'];
        yield 'a list of an interface' => [InterfaceList::class, '::$names', 'E6'];
        yield 'a limit for another type' => [UselessLimit::class, '::$name', 'E6'];
        yield 'an aggregate' => [Parcel::class, '', 'E6'];
    }

    #[TestWith([10, 10], 'when the route accepts less than usual')]
    #[TestWith([500, 20], 'when the route accepts more than usual')]
    public function testNeverGivesMoreItemsThanTheRouteAccepts(int $accepted, int $given): void
    {
        $reader = new TypeReader(maxPage: $accepted)->input(PageRequest::class);
        $page = $reader->readFields([], new FieldPath(new Faults()));

        self::assertInstanceOf(PageRequest::class, $page);
        self::assertSame($given, $page->limit);
    }

    public function testRefusesAFieldThatIsComputed(): void
    {
        self::assertSame('Ada', new ComputedInput()->name);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E6)');

        new TypeReader()->object(ComputedInput::class);
    }
}
