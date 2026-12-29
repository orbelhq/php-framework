<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Tests\Validation\Visits\PlanVisitInput;
use Orbel\Validation\Between;
use Orbel\Validation\Length;
use Orbel\Validation\Limits;
use Orbel\Validation\OneOf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use ReflectionProperty;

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

    #[TestWith(['note'], 'a text')]
    #[TestWith(['language'], 'a text among several')]
    #[TestWith(['phones'], 'a list')]
    #[TestWith(['guests'], 'a number')]
    public function testAcceptsALimitThatItsTypeChecks(string $field): void
    {
        $limits = Limits::of(new ReflectionProperty(PlanVisitInput::class, $field), $field);

        self::assertCount(1, array_filter([$limits->between, $limits->length, $limits->choice]));
    }

    #[DataProvider('uselessLimits')]
    public function testRefusesALimitThatNothingChecks(Closure $action): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E6)');

        Limits::of(new ReflectionParameter($action, 0), 'Visit::$field');
    }

    /** @return iterable<string, array{Closure}> */
    public static function uselessLimits(): iterable
    {
        yield 'a length for a number' => [static fn(#[Length(1, 2)] int $sent): int => $sent];
        yield 'a length for a boolean' => [static fn(#[Length(1, 2)] bool $sent): bool => $sent];
        yield 'a choice for a number' => [static fn(#[OneOf('a')] int $sent): int => $sent];
        yield 'a choice for a time' => [static fn(#[OneOf('a')] DateTimeImmutable $sent): object => $sent];
        yield 'two numbers for a text' => [static fn(#[Between(1, 2)] string $sent): string => $sent];
        yield 'a length beside a choice' => [static fn(#[Length(1, 2), OneOf('a')] string $sent): string => $sent];
    }
}
