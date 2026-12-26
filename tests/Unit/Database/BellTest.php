<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Bell;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * The bell of two workers: each has the pipe open on its own.
 */
final class BellTest extends TestCase
{
    /** The longest wait of a bell, in milliseconds. */
    private const float PAUSE = 10.0;

    private string $database;

    #[Override]
    protected function setUp(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-bell-' . bin2hex(random_bytes(4));
        Folders::create($folder, Folders::PRIVATE_FOLDER);
        $this->database = $folder . '/database.sqlite';
        Files::write($this->database, '');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove(dirname($this->database));
    }

    public function testARingEndsOneWait(): void
    {
        $writer = Bell::of($this->database);
        $waiter = Bell::of($this->database);
        $writer->ring();
        $writer->ring();

        self::assertLessThan(self::PAUSE, self::wait($waiter));
        self::assertGreaterThanOrEqual(self::PAUSE, self::wait($waiter));
    }

    /**
     * Nobody waits for most of the rings: they never block the one that writes, nor stay for the next wait.
     */
    public function testAPipeFullOfRingsIsEmptiedAtOnce(): void
    {
        $bell = Bell::of($this->database);

        for ($ring = 0; $ring < 70_000; ++$ring) {
            $bell->ring();
        }

        self::assertLessThan(self::PAUSE, self::wait($bell));
        self::assertGreaterThanOrEqual(self::PAUSE, self::wait($bell));
    }

    public function testWithoutAPipeTheWaitIsShort(): void
    {
        Files::write($this->database . '-bell', '');
        $bell = Bell::of($this->database);
        $bell->ring();
        $waited = self::wait($bell);

        self::assertGreaterThanOrEqual(self::PAUSE / 40, $waited);
        self::assertSame('', Files::contents($this->database . '-bell'));
    }

    /**
     * @return float how long the bell waited, in milliseconds
     */
    private static function wait(Bell $bell): float
    {
        $start = hrtime(true);
        $bell->wait();

        return (hrtime(true) - $start) / 1_000_000;
    }
}
