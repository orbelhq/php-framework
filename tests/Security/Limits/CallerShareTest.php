<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use Closure;
use Orbel\Security\Limits\CallerShare;
use Orbel\Security\Limits\ConcurrencyLimit;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Security\PrivateFolder;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallerShareTest extends TestCase
{
    /** @param list<string> $callers */
    #[TestWith([['ann', 'ann']], 'its whole share')]
    #[TestWith([['ann', 'ann', 'tom']], 'another caller beside it')]
    #[TestWith([['ann', 'tom', 'ann', 'tom']], 'two callers in turn')]
    public function testGivesAPlace(array $callers): void
    {
        self::assertSame('done', self::atOnce($callers)());
    }

    /** @param list<string> $callers */
    #[TestWith([['ann', 'ann', 'ann']], 'more than its share')]
    #[TestWith([['ann', 'ann', 'tom', 'ann']], 'more than its share beside another')]
    #[TestWith([['ann', 'ann', 'tom', 'tom', 'eve']], 'no place left')]
    public function testRefusesAPlace(array $callers): void
    {
        $this->expectException(ConcurrencyLimitReached::class);

        self::atOnce($callers)();
    }

    public function testTakesNothingWhileAnotherThreadCounts(): void
    {
        $files = PrivateFolder::in(sys_get_temp_dir()) . '/' . getmypid() . '-counted-';
        $turn = fopen("{$files}turn", 'c');
        self::assertNotFalse($turn);
        flock($turn, LOCK_EX);

        self::assertNull(new CallerShare('ann', 2, 4)->take($files, static fn() => self::fail('It took a place.')));
    }

    public function testForgetsTheWorksThatAreDone(): void
    {
        foreach (range(1, 3) as $time) {
            self::assertSame('done', self::atOnce(['ann', 'ann'])(), "Time {$time}");
        }
    }

    /**
     * Each work is done during the one before.
     *
     * @param list<string> $callers
     * @return Closure(): string
     */
    private static function atOnce(array $callers): Closure
    {
        $work = static fn(): string => 'done';

        foreach (array_reverse($callers) as $caller) {
            $limit = new ConcurrencyLimit('shared', places: 4, seconds: 0.05, share: new CallerShare($caller, 2, 4));
            $work = static fn(): string => $limit->run($work);
        }

        return $work;
    }
}
