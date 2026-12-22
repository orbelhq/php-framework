<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * Two workers that change one table never write over each other: a writer waits for the lock of the table, then
 * reads the rows stored meanwhile.
 */
final class JsonTableLockTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-table-lock-' . bin2hex(random_bytes(4)) . '/rows.json';
        Folders::create(dirname($this->file), Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove(dirname($this->file));
    }

    public function testAWriterWaitsForTheLockAndKeepsTheRowsStoredMeanwhile(): void
    {
        // The writer starts before the lock is taken: it would hold a copy of the lock otherwise.
        [$writer, $pipes] = $this->startWriter();

        try {
            self::assertSame("ready\n", fgets($pipes[1]));
            $this->storeWhileTheWriterWaits($pipes[0]);
        } finally {
            self::assertSame(0, proc_close($writer));
        }

        $rows = [1 => ['id' => 1, 'name' => 'Ada'], 2 => ['id' => 2, 'name' => 'Grace']];
        self::assertSame($rows, new JsonTable($this->file)->findMany([1, 2]));
        self::assertSame(0o600, fileperms($this->file . '.lock') & 0o777);
    }

    public function testOneOfManyWritersAtOnceStoresAUniqueValue(): void
    {
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $users = new Orbel\Data\JsonTable($argv[2], static fn(): array => ['email']);
            try {
                $users->insert(['email' => 'ada@example.com']);
            } catch (Orbel\Http\HttpException $error) {
                exit($error->status === 409 ? 9 : 1);
            }
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->file];
        $writers = array_map(static fn(): mixed => proc_open($command, [], $pipes), range(1, 8));
        $ended = static fn(mixed $writer): int => is_resource($writer) ? proc_close($writer) : -1;
        $exits = array_map($ended, $writers);
        sort($exits);

        self::assertSame([0, 9, 9, 9, 9, 9, 9, 9], $exits);
    }

    /**
     * Takes the lock of the table, tells the writer to insert, and stores a row while the writer waits for the lock.
     *
     * @param resource $input
     */
    private function storeWhileTheWriterWaits($input): void
    {
        $lock = Files::open($this->file . '.lock', Files::PRIVATE_FILE);
        $lock->lock(LOCK_EX);
        fwrite($input, "insert\n");
        fclose($input);
        usleep(200_000);
        Files::replace($this->file, '{"1": {"name": "Ada"}}', Files::PRIVATE_FILE);
        $lock->close();
    }

    /**
     * Starts a process that says it is ready, then inserts a row once it is told to.
     *
     * @return array{resource, array<int, resource>}
     */
    private function startWriter(): array
    {
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            echo "ready\n";
            fgets(STDIN);
            new Orbel\Data\JsonTable($argv[2])->insert(['name' => 'Grace']);
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->file];
        $writer = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($writer);

        return [$writer, $pipes];
    }
}
