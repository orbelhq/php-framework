<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Mapping;

use LogicException;
use Orbel\Domain\FileId;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Tests\Persistence\Warehouse\Aisle;
use Orbel\Tests\Persistence\Warehouse\Album;
use Orbel\Tests\Persistence\Warehouse\Ambiguous;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\Doll;
use Orbel\Tests\Persistence\Warehouse\Fieldless;
use Orbel\Tests\Persistence\Warehouse\FloatRate;
use Orbel\Tests\Persistence\Warehouse\Noted;
use Orbel\Tests\Persistence\Warehouse\Photo;
use Orbel\Tests\Persistence\Warehouse\Price;
use Orbel\Tests\Persistence\Warehouse\Shelving;
use Orbel\Tests\Persistence\Warehouse\Unkept;
use Orbel\Tests\Persistence\Warehouse\Unlisted;
use Orbel\Tests\Persistence\Warehouse\Versioned;
use Orbel\Tests\Persistence\Warehouse\WeighedOnce;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MappingsTest extends TestCase
{
    public function testKnowsAnEntityByItsIdentifier(): void
    {
        $classes = [Box::class, Price::class, WeighedOnce::class];
        $mappings = new Mappings($classes);

        $areEntities = array_map(static fn(string $class): bool => $mappings->of($class)->isEntity(), $classes);

        self::assertSame([true, false, false], $areEntities);
    }

    public function testNamesTheFilesOfAnAggregateWhereverTheyAre(): void
    {
        $album = new Album(
            new CrateId('a1'),
            new FileId('cover'),
            new Photo('The beach', new FileId('favorite')),
            [new Photo('The boat', new FileId('first')), new Photo('The sun', new FileId('second'))],
        );
        $mapping = new Mappings([Album::class])->of(Album::class);

        self::assertSame(['cover', 'favorite', 'first', 'second'], $mapping->files($album));
        self::assertSame([], $mapping->files(new Album(new CrateId('a2'))));
    }

    public function testRefusesAListOfSomethingThatIsNotAClass(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Shelving::$cleaned is a list of DateTimeInterface, which is not a class (E6).');

        new Mappings([Shelving::class])->of(Shelving::class);
    }

    /** @param class-string $class */
    #[TestWith([FloatRate::class, 'FloatRate::$rate has a type that the core does not store.'], 'a float')]
    #[TestWith([Doll::class, 'Matryoshka::$inside has a type that the core does not store.'], 'a loop')]
    #[TestWith([Noted::class, 'EmptyFirst::$note is the first field of its value, so it is never empty'])]
    #[TestWith([Unlisted::class, 'Unlisted::$boxes is a list. Say what it holds'], 'a list of nobody knows what')]
    #[TestWith([Fieldless::class, 'Fieldless has no field in its constructor'], 'nothing to store')]
    #[TestWith([Unkept::class, 'Unkept::$name is not a property.'], 'a parameter that is not kept')]
    public function testRefusesAFieldThatItCannotStore(string $class, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new Mappings([$class])->of($class);
    }

    /** @param class-string $class */
    #[TestWith([Versioned::class, 'Versioned has two uses for the column version.'], 'the version of the core')]
    #[TestWith([Aisle::class, 'Slot has two uses for the column position.'], 'the place in a list')]
    #[TestWith([Ambiguous::class, 'Ambiguous has two uses for the column price_currency.'], 'twice the same name')]
    public function testRefusesTwoUsesOfAColumn(string $class, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new Mappings([$class])->of($class);
    }

    public function testRefusesAClassThatItDidNotReadAtTheStart(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('did not read it at the start');

        new Mappings([])->of(Box::class);
    }
}
