<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\Endpoint\RouteTime;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RouteTimeTest extends TestCase
{
    private const int LATE = 1_050_000;

    #[TestWith([30, 30], 'the rest of its time')]
    #[TestWith([2, 10], 'ten seconds when less is left')]
    public function testLeavesTimeToReadAndAnswerAfterAWrite(int $routeSeconds, int $expected): void
    {
        $time = self::time();

        $left = $time->during($routeSeconds, null, static function () use ($time): int {
            $time->duringWrite(static fn(): null => null);

            return self::limit();
        });

        self::assertSame($expected, $left);
    }

    public function testLeavesTimeToFinishAWrite(): void
    {
        $time = self::time();

        self::assertSame(312, $time->during(2, null, static fn(): int => $time->duringWrite(self::limit(...))));
    }

    public function testKeepsTheTimeOfAWriteThatTriesToBeginAnother(): void
    {
        $time = self::time();

        $left = $time->during(2, null, static fn(): int => $time->duringWrite(static function () use ($time): int {
            $time->duringWrite(static fn(): null => null);

            return self::limit();
        }));

        self::assertSame(312, $left);
    }

    public function testFinishesALateWriteThenBeginsNothingElse(): void
    {
        $calls = new CallTime();
        $time = new RouteTime($calls);

        [$stored, $refusals] = $time->during(1, null, static fn(): array => [
            $time->duringWrite(self::late(static fn(): string => 'stored')),
            [
                self::refusal(static fn(): mixed => $time->duringWrite(static fn(): null => null)),
                self::refusal($calls->end(...)),
            ],
        ]);

        self::assertSame('stored', $stored);
        self::assertSame([
            'The time of the route is over, so nothing more is stored. Give it more with ->timeout(…) (T15).',
            'The time of the route or the background work is over, so nothing more is called. '
                . 'Give it more with ->timeout(…) (T15, F12).',
        ], $refusals);
    }

    public function testOnlyAnswersAfterALateWriteThatFails(): void
    {
        $time = self::time();
        $fail = self::late(static fn(): never => throw new RuntimeException('Nothing is stored.'));

        $left = $time->during(1, null, static function () use ($time, $fail): int {
            self::assertSame('Nothing is stored.', self::refusal(static fn(): mixed => $time->duringWrite($fail)));

            return self::limit();
        });

        self::assertSame(1, $left);
    }

    public function testKeepsTheTimeToAnswerWhenTheNextWriteFails(): void
    {
        $time = self::time();

        $left = $time->during(2, null, static function () use ($time): int {
            $time->duringWrite(static fn(): null => null);
            self::refusal(static fn() => $time->duringWrite(static fn() => throw new RuntimeException('Refused.')));

            return self::limit();
        });

        self::assertSame(10, $left);
    }

    public function testLeavesTheLimitOnceTheRequestHasEnded(): void
    {
        $time = self::time();
        $time->during(2, null, static fn(): null => null);

        self::assertSame(2, $time->duringWrite(self::limit(...)));
    }

    public function testLeavesTheLimitOfAProgramThatAnswersNoRequest(): void
    {
        set_time_limit(70);
        $time = self::time();

        self::assertSame(70, $time->duringWrite(self::limit(...)));
        self::assertSame(70, self::limit());
    }

    private static function time(): RouteTime
    {
        return new RouteTime(new CallTime());
    }

    private static function limit(): int
    {
        return (int) ini_get('max_execution_time');
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return Closure(): T
     */
    private static function late(Closure $work): Closure
    {
        return static function () use ($work): mixed {
            usleep(self::LATE);

            return $work();
        };
    }

    /** @param Closure(): mixed $work */
    private static function refusal(Closure $work): string
    {
        try {
            $work();
        } catch (LogicException|RuntimeException $refusal) {
            return $refusal->getMessage();
        }

        return '';
    }
}
