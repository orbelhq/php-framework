<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation;

use Closure;
use LogicException;
use Orbel\Validation\Between;
use Orbel\Validation\Length;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LimitsTest extends TestCase
{
    /** @param Closure(): object $limit */
    #[DataProvider('impossibleLimits')]
    public function testRefusesALimitThatAcceptsNothing(Closure $limit): void
    {
        $this->expectException(LogicException::class);

        $limit();
    }

    /** @return iterable<string, array{Closure(): object}> */
    public static function impossibleLimits(): iterable
    {
        yield 'between' => [static fn(): Between => new Between(5, 1)];
        yield 'length' => [static fn(): Length => new Length(5, 1)];
    }

    public function testAcceptsALimitWithOneValue(): void
    {
        self::assertSame([5, 5], [new Between(5, 5)->max, new Length(5, 5)->max]);
    }
}
