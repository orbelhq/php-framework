<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Scheduling;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Jobs\Schedule;
use Orbel\Jobs\Scheduling\ItemQuery;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\CountBread;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use Orbel\Tests\Jobs\Declared;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ItemQueryTest extends TestCase
{
    public function testReadsTheIdentifiersOfTheQuery(): void
    {
        self::assertSame(['b1', 'b2'], self::read(new BreadQueries([new BreadId('b1'), new BreadId('b2')])));
    }

    public function testRefusesAListThatHoldsSomethingElse(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('gives something that is not an identifier (F33).');

        self::read(new BreadQueries(['b1']));
    }

    /** @param Closure(): Schedule $declare */
    #[DataProvider('wrongLists')]
    public function testRefusesAQueryThatListsNoIdentifier(Closure $declare): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('takes the caller, and says which identifiers it lists');

        Declared::schedule($declare);
    }

    /** @return iterable<string, array{Closure(): Schedule}> */
    public static function wrongLists(): iterable
    {
        $schedule = static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class);

        yield 'without its class' => [static fn() => $schedule()->each(BreadQueries::class, 'listWithoutItsClass')];
        yield 'another class' => [static fn() => $schedule()->each(BreadQueries::class, 'listQueries')];
        yield 'a value that nobody gives' => [static fn() => $schedule()->each(BreadQueries::class, 'listFrom')];
    }

    public function testRefusesAQueryWithoutItsCaller(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('BreadQueries::listWithoutItsCaller() begins with (Caller $caller) (E6).');

        Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listWithoutItsCaller'));
    }

    public function testRefusesAnActionThatDoesNotTakeTheItem(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CountBread::run() does not take the ' . BreadId::class);

        ItemQuery::of(BreadQueries::class, 'listStaleBread', CountBread::class);
    }

    /** @return list<string> */
    private static function read(BreadQueries $queries): array
    {
        $items = ItemQuery::of(BreadQueries::class, 'listStaleBread', ThrowBread::class);

        return $items->reader(static fn(): BreadQueries => $queries)(Caller::system(new DateTimeImmutable()));
    }
}
