<?php

declare(strict_types=1);

namespace Orbel\Tests\Files;

use Closure;
use Orbel\Files\TemporaryFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TemporaryFileTest extends TestCase
{
    public function testLeavesNothingWhenNobodyHoldsIt(): void
    {
        $file = TemporaryFile::open();
        $path = stream_get_meta_data($file->stream)['uri'] ?? '';
        self::assertFileExists($path);

        unset($file);

        self::assertFileDoesNotExist($path);
    }

    public function testRecognizesItsTypeFromItsContent(): void
    {
        $file = TemporaryFile::open();
        $file->write('%PDF');
        $file->write('-1.7');

        self::assertSame(['application/pdf', 8], [$file->type(), $file->size()]);
    }

    public function testSaysThatTheDiskIsFull(): void
    {
        $file = TemporaryFile::open();

        $this->expectExceptionObject(new RuntimeException('A temporary file was not written. Is the disk full?'));

        self::withLimit(POSIX_RLIMIT_FSIZE, static fn() => $file->write('Paid'));
    }

    public function testSaysThatACopyIsNotWhole(): void
    {
        $file = TemporaryFile::open();
        $file->write('Paid');
        $copy = sys_get_temp_dir() . '/copy_' . bin2hex(random_bytes(8));

        $this->expectExceptionObject(new RuntimeException('A file was not stored. Is the disk full?'));

        try {
            self::withLimit(POSIX_RLIMIT_FSIZE, static fn() => $file->copyTo($copy));
        } finally {
            unlink($copy);
        }
    }

    public function testSaysThatTheSystemGivesNoFile(): void
    {
        $this->expectExceptionObject(new RuntimeException('The temporary folder refuses a file.'));

        self::withLimit(POSIX_RLIMIT_NOFILE, TemporaryFile::open(...));
    }

    /** @param Closure(): mixed $work runs while this program can write or open nothing more */
    private static function withLimit(int $resource, Closure $work): void
    {
        $limits = posix_getrlimit($resource);
        $soft = self::limit($limits[0] ?? 0);
        $hard = self::limit($limits[1] ?? 0);
        pcntl_signal(SIGXFSZ, SIG_IGN);
        set_error_handler(static fn(): bool => true, E_WARNING | E_NOTICE);
        posix_setrlimit($resource, 0, $hard);

        try {
            $work();
        } finally {
            posix_setrlimit($resource, $soft, $hard);
            restore_error_handler();
            pcntl_signal(SIGXFSZ, SIG_DFL);
        }
    }

    private static function limit(int|string $given): int
    {
        return is_int($given) ? $given : POSIX_RLIMIT_INFINITY;
    }

    public function testGivesALargeContentPieceByPieceAndAgain(): void
    {
        $file = TemporaryFile::open();
        $file->write(str_repeat('a', 200_000));

        $first = iterator_to_array($file->pieces());
        $again = iterator_to_array($file->pieces());

        self::assertSame(200_000, strlen(implode('', $first)));
        self::assertLessThanOrEqual(65_536, max(0, ...array_map(strlen(...), $first)));
        self::assertSame($first, $again);
    }
}
