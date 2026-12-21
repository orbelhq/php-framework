<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Cache;

use Orbel\Cache\Entry;
use Orbel\Cache\Expiring;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * Another worker may store a key while a reader finds its old entry expired: the reader deletes nothing it has not
 * read again under the lock of the key.
 */
final class CacheLockTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/orbel-cache-lock-' . bin2hex(random_bytes(4));
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testAReaderOfAnExpiredEntryKeepsTheOneStoredMeanwhile(): void
    {
        $file = $this->expiredEntry();
        // The reader starts before the lock is taken: it would hold a copy of the lock otherwise.
        [$reader, $pipes] = $this->startReader();

        try {
            self::assertSame("ready\n", fgets($pipes[1]));
            $this->storeWhileTheReaderWaits($file, $pipes[0]);
            self::assertSame('fresh', stream_get_contents($pipes[1]));
        } finally {
            self::assertSame(0, proc_close($reader));
        }

        self::assertFileExists($file);
    }

    /**
     * Writes an expired entry of `k` and returns its file.
     */
    private function expiredEntry(): string
    {
        $file = sprintf('%s/%s.cache', $this->directory, hash('sha256', 'k'));
        Files::write($file, new Entry('k', new Expiring('old', time() - 1))->encode());

        return $file;
    }

    /**
     * Takes the lock of `k`, tells the reader to read, and stores a fresh entry while the reader waits for the lock.
     *
     * @param resource $input
     */
    private function storeWhileTheReaderWaits(string $file, $input): void
    {
        $path = sprintf('%s/%s.lock', $this->directory, substr(hash('sha256', 'k'), 0, 2));
        $lock = Files::open($path, Files::PRIVATE_FILE);
        $lock->lock(LOCK_EX);
        fwrite($input, "read\n");
        fclose($input);
        usleep(200_000);
        Files::replace($file, new Entry('k', new Expiring('fresh', time() + 60))->encode(), Files::PRIVATE_FILE);
        $lock->close();
    }

    /**
     * Starts a process that opens the cache, says it is ready, then reads the entry `k` once it is told to.
     *
     * @return array{resource, array<int, resource>}
     */
    private function startReader(): array
    {
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $cache = new Orbel\Cache\Cache($argv[2]);
            $cache->has('warm');
            echo "ready\n";
            fgets(STDIN);
            echo $cache->get('k', 'missing');
            PHP;
        $command = [PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->directory];
        $reader = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($reader);

        return [$reader, $pipes];
    }
}
