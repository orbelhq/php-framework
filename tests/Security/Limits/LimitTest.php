<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use LogicException;
use Orbel\Security\Limits\Limit;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LimitTest extends TestCase
{
    #[TestDox('Reads "$text"')]
    #[TestWith(['1 per second', 1, 1])]
    #[TestWith(['5 per 15 minutes', 5, 900])]
    #[TestWith(['20 per hour', 20, 3_600])]
    #[TestWith(['1000 per 2 days', 1_000, 172_800])]
    public function testReadsASentence(string $text, int $requests, int $seconds): void
    {
        $limit = Limit::read($text, ['caller']);

        self::assertSame([$text, $requests, $seconds], [$limit->name, $limit->requests, $limit->seconds]);
    }

    public function testSaysWhoIsCounted(): void
    {
        self::assertSame('5 per hour per ip and email', Limit::read('5 per hour', ['ip', 'email'])->sentence());
    }

    /** @param list<string> $per */
    #[TestDox('Refuses "$text" per $per')]
    #[TestWith(['ten per hour', ['ip']], 'a number in letters')]
    #[TestWith(['0 per hour', ['ip']], 'nothing')]
    #[TestWith(['10 per 0 hours', ['ip']], 'no time')]
    #[TestWith(['10 per month', ['ip']], 'a time that has no fixed length')]
    #[TestWith(['10 per hour', []], 'nobody to count')]
    public function testRefusesAnotherSentence(string $text, array $per): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("\"{$text}\" is not a limit.");

        Limit::read($text, $per);
    }

    /** A turn that starts again too soon would call the first company more often than the others. */
    public function testCountsTheTurnsForAYear(): void
    {
        self::assertSame(31_536_000, Limit::turns()->seconds);
    }

    public function testNamesWhatItCounts(): void
    {
        self::assertSame('3 per hour per phone and ip', Limit::read('3 per hour', ['phone', 'ip'])->name);
    }
}
