<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\ProjectStore;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;

final class ProjectStoreTest extends TestCase
{
    public function testGoesOnWhenTheDriverFails(): void
    {
        $logs = Reader::ofTheLogs();

        self::assertNull(new ProjectStore(new ProjectCache(failure: 'The disk is gone.'))->read('best-sellers'));

        self::assertSame(['The disk is gone.'], array_column($logs->lines(), 'exception.message'));
    }

    public function testSaysThatTheDriverDidNothing(): void
    {
        $logs = Reader::ofTheLogs();
        $store = new ProjectStore(new ProjectCache(isFull: true));

        $store->write('best-sellers', 'text', 60);
        $store->remove('best-sellers');

        self::assertSame(
            ['The value was not kept.', 'The value was not removed.'],
            array_column($logs->lines(), 'exception.message'),
        );
    }

    /** PHP gives no APCu to a command, unless its settings say so. */
    public function testMakesNobodyWaitWithoutApcu(): void
    {
        $command = [PHP_BINARY, '-d', 'apc.enable_cli=0', __DIR__ . '/without-apcu.php'];
        $program = proc_open($command, [1 => ['pipe', 'w']], $pipes);

        self::assertIsResource($program);
        self::assertSame('true', stream_get_contents($pipes[1] ?? self::fail('It says nothing.')));
    }
}
