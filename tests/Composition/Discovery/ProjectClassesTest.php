<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Discovery;

use Orbel\Composition\Discovery\ProjectClasses;
use Orbel\Tests\Persistence\Warehouse\BoxView;
use Orbel\Tests\Persistence\Warehouse\DeliveryView;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Persistence\Warehouse\Price;
use Orbel\Tests\Persistence\Warehouse\Weight;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\ParcelQueries;
use Witness\Parcels\Application\ParcelView;
use Witness\Parcels\Domain\Parcel;
use Witness\Parcels\Domain\ParcelRepository;

final class ProjectClassesTest extends TestCase
{
    public function testFollowsTheViewsAndTheValuesFromFieldToField(): void
    {
        $classes = ProjectClasses::andWhatTheyName([DeliveryView::class]);

        self::assertSame([DeliveryView::class, Price::class, BoxView::class, Label::class, Weight::class], $classes);
    }

    public function testFollowsWhatAMethodAnswersToo(): void
    {
        self::assertContains(ParcelView::class, ProjectClasses::andWhatTheyName([ParcelQueries::class]));
    }

    #[TestWith(['Optional', '?%s'], 'or nothing')]
    #[TestWith(['Either', '%s|string'], 'or a text')]
    #[TestWith(['Both', '(%s&Countable)|null'], 'that is also something else')]
    public function testFollowsAValue(string $name, string $type): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'orbel');
        $answer = sprintf($type, '\\' . Weight::class);
        file_put_contents($file, "<?php interface {$name} { public function weigh(): {$answer}; }");
        require $file;

        self::assertTrue(interface_exists($name));
        self::assertSame([$name, Weight::class], ProjectClasses::andWhatTheyName([$name]));
    }

    public function testFollowsAnAggregate(): void
    {
        self::assertContains(Parcel::class, ProjectClasses::andWhatTheyName([ParcelRepository::class]));
    }
}
