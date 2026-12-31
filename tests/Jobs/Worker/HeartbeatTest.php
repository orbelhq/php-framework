<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Tests\Jobs\Workshop;
use PHPUnit\Framework\TestCase;

final class HeartbeatTest extends TestCase
{
    public function testSaysUntilWhenItCanStaySilent(): void
    {
        $file = Workshop::folder() . '/heartbeat';

        new Heartbeat($file, posix_getppid())->promise(90_000);

        self::assertEqualsWithDelta(90, ((int) file_get_contents($file) - hrtime(true)) / 1_000_000_000, 1);
    }

    public function testKnowsWhetherTheMainProcessIsThere(): void
    {
        self::assertTrue(new Heartbeat('', posix_getppid())->isHeard());
        self::assertFalse(new Heartbeat('', posix_getpid())->isHeard());
    }
}
