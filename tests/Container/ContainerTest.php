<?php

declare(strict_types=1);

namespace Orbel\Tests\Container;

use DateTimeImmutable;
use LogicException;
use Orbel\Container\Container;
use Orbel\Discovery\ProjectFolder;
use Orbel\Number\Number;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Witness\Parcels\Application\WeighParcelInput;
use Witness\Parcels\Domain\ParcelId;

final class ContainerTest extends TestCase
{
    /** @param class-string $class */
    #[TestWith([ParcelId::class, 'asks for $value. A constructor only receives classes'], 'a text')]
    #[TestWith([WeighParcelInput::class, 'would keep $grams from one request to the next.'], 'a class that changes')]
    #[TestWith([DateTimeImmutable::class, 'cannot be built for a constructor'], 'a class of PHP')]
    #[TestWith([Number::class, 'cannot be built for a constructor'], 'a class of the core')]
    public function testRefusesAClassThatCannotLiveAsLongAsTheServer(string $class, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        new Container(new ProjectFolder(__DIR__), [])->get($class);
    }
}
