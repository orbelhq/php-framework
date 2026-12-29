<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Console\BackupCommand;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class BackupCommandTest extends TestCase
{
    public function testAsksInWhichFolder(): void
    {
        $backup = TestDatabase::empty('sqlite:')->connection->engine->backup();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('(G5)');

        new BackupCommand(new BackupFiles($backup, new MovingClock()))->run([], static function (): void {});
    }
}
