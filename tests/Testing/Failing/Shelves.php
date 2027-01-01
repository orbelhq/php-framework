<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing\Failing;

use LogicException;
use Orbel\Observability\Log;
use Override;
use PHPUnit\Framework\TestCase;

/** PHPUnit does not find this class by itself: LogsOnFailureTest runs it in another process. */
final class Shelves extends TestCase
{
    public function testFills(): void
    {
        Log::info('shelf.filled', 'Shelf filled');

        self::assertNotSame('', getcwd());
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        Log::info('shelf.kept', 'Shelf kept');

        throw new LogicException('No more room');
    }
}
