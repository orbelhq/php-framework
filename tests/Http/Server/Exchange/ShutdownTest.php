<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Server\Exchange\Shutdown;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

final class ShutdownTest extends TestCase
{
    #[Before]
    #[After]
    public function forget(): void
    {
        apcu_clear_cache();
    }

    public function testTellsTheOtherThreads(): void
    {
        $beforeIt = new Shutdown()->hasBegun();

        new Shutdown()->begin();

        self::assertSame([false, true], [$beforeIt, new Shutdown()->hasBegun()]);
    }
}
