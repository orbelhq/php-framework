<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use ArrayIterator;
use Orbel\Persistence\Backup\CopyPieces;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CopyPiecesTest extends TestCase
{
    public function testWritesThemInTheirOrder(): void
    {
        $file = sys_get_temp_dir() . '/copy_' . bin2hex(random_bytes(6));

        CopyPieces::write(new ArrayIterator(['CREATE ', 'TABLE']), $file);

        self::assertStringEqualsFile($file, 'CREATE TABLE');
    }

    public function testSaysThatTheDiskIsFull(): void
    {
        set_error_handler(static fn(): bool => true, E_NOTICE);
        $this->expectExceptionObject(new RuntimeException('/dev/full cannot be written. Is the disk full?'));

        try {
            CopyPieces::write(new ArrayIterator(['CREATE TABLE']), '/dev/full');
        } finally {
            restore_error_handler();
        }
    }
}
