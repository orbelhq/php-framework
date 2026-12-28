<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Conflict;
use Orbel\Kernel\Primitives\DomainError;
use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Missing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DomainErrorTest extends TestCase
{
    /** @param class-string<DomainError> $kind */
    #[DataProvider('kinds')]
    public function testRefusesWithItsKindItsCodeAndItsSentence(string $kind): void
    {
        try {
            $kind::when(true, 'order_empty', 'An order has at least one line.');
            self::fail('Nothing was refused.');
        } catch (DomainError $refusal) {
            self::assertSame($kind, $refusal::class);
            self::assertSame('order_empty', $refusal->reason);
            self::assertSame('An order has at least one line.', $refusal->getMessage());
        }
    }

    /** @param class-string<DomainError> $kind */
    #[DataProvider('kinds')]
    public function testAcceptsWhenNothingIsWrong(string $kind): void
    {
        $this->expectNotToPerformAssertions();

        $kind::when(false, 'order_empty', 'An order has at least one line.');
    }

    /** @return iterable<string, array{class-string<DomainError>}> */
    public static function kinds(): iterable
    {
        yield 'never possible' => [Invalid::class];
        yield 'not possible now' => [Conflict::class];
        yield 'not found' => [Missing::class];
    }
}
