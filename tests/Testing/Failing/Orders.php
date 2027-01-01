<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing\Failing;

use LogicException;
use Orbel\Observability\Log;
use Orbel\Testing\TestProject;
use Override;
use PHPUnit\Framework\TestCase;

/** PHPUnit does not find this class by itself: LogsOnFailureTest runs it in another process. */
final class Orders extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        chdir(dirname(__DIR__) . '/Bookshop');
        new TestProject();
    }

    #[Override]
    protected function tearDown(): void
    {
        Log::info('order.closed', 'Order closed');
    }

    public function testPlaces(): void
    {
        Log::error('order.placed', 'Order placed');

        self::assertNotSame('', getcwd());
    }

    public function testPays(): void
    {
        Log::info('order.refused', 'Order refused');
        ob_start();

        throw new LogicException('No more stock');
    }

    public function testCounts(): void
    {
        Log::info('order.counted', 'Order counted');

        self::assertCount(1, []);
    }
}
