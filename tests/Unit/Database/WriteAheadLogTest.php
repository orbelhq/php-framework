<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\WriteAheadLog;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\Processes;
use Orbel\Tests\Fixtures\RefusingPdo;
use PDOException;
use PHPUnit\Framework\TestCase;

final class WriteAheadLogTest extends TestCase
{
    public function testItIsAskedForAgainWhileOtherProcessesAskForItToo(): void
    {
        $pdo = new RefusingPdo(5, 2);
        WriteAheadLog::start($pdo, 3);

        self::assertSame(3, $pdo->asked);
    }

    public function testItIsNotAskedForForever(): void
    {
        $this->expectExceptionObject(new PDOException('refused'));

        WriteAheadLog::start(new RefusingPdo(5, 2), 2);
    }

    public function testAnotherErrorIsThrownAtOnce(): void
    {
        $pdo = new RefusingPdo(10, 1);

        try {
            WriteAheadLog::start($pdo);
            self::fail('The error was hidden.');
        } catch (PDOException) {
            self::assertSame(1, $pdo->asked);
        }
    }

    public function testADatabaseOfAFileHasItsLog(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-log-' . bin2hex(random_bytes(4));
        $database = Database::open('sqlite:' . $folder . '/database.sqlite', '');

        self::assertSame([['journal_mode' => 'wal']], $database->select('PRAGMA journal_mode'));
        Folders::remove($folder);
    }

    public function testManyProcessesOpenANewFileAtOnce(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-log-' . bin2hex(random_bytes(4));
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            time_sleep_until((float) $argv[3]);
            Orbel\Database\Database::open('sqlite:' . $argv[2] . '/database.sqlite', '')->select('SELECT 1');
            PHP;
        $start = (string) (microtime(true) + 0.3);
        $exits = Processes::exits([PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $folder, $start], 8);
        Folders::remove($folder);

        self::assertSame(array_fill(0, 8, 0), $exits);
    }
}
