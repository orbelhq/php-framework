<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Testing\TestLogs;
use PHPUnit\Framework\TestCase;

final class TestLogsTest extends TestCase
{
    public function testKeepsTheLinesUntilTheyAreErased(): void
    {
        $logs = TestLogs::keep();

        TestLogs::output()->write("one\n");
        TestLogs::output()->write("two\n");
        $before = $logs->text();
        $logs->erase();
        TestLogs::output()->write("three\n");

        self::assertSame(["one\ntwo\n", "three\n"], [$before, $logs->text()]);
        $logs->stop();
    }

    public function testStartsAgainAfterMoreLinesThanTheMemoryHolds(): void
    {
        $logs = TestLogs::keep();

        for ($line = 0; $line < 30; $line++) {
            TestLogs::output()->write(str_repeat('one', 30_000));
        }

        $size = strlen($logs->text());
        $logs->erase();
        TestLogs::output()->write("two\n");

        self::assertSame([2_700_000, "two\n"], [$size, $logs->text()]);
        $logs->stop();
    }

    public function testKeepsMoreLinesThanItWouldShow(): void
    {
        $logs = TestLogs::keep();
        $kept = TestLogs::level();

        $logs->stop();

        self::assertSame(['info', 'error'], [$kept, TestLogs::level()]);
    }
}
