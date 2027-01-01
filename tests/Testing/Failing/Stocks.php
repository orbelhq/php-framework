<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing\Failing;

use LogicException;
use Orbel\Observability\Log;
use Override;
use PHPUnit\Framework\TestCase;

/** PHPUnit does not find this class by itself: LogsOnFailureTest runs it in another process. */
final class Stocks extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        Log::info('stock.lost', 'Stock lost');

        throw new LogicException('No stock');
    }

    public function testAdds(): void
    {
        self::assertNotSame('', getcwd());
    }

    public function testRemoves(): void
    {
        self::assertNotSame('', getcwd());
    }
}
