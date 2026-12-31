<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Closure;
use Orbel\Persistence\Backup\BackupFolder;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupFolderTest extends TestCase
{
    private string $path = '';

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/backups_' . bin2hex(random_bytes(6));
    }

    public function testSaysThatItCannotCreateTheFolder(): void
    {
        file_put_contents($this->path, 'a file, not a folder');

        $this->expectExceptionObject(new RuntimeException("The folder {$this->path} cannot be created."));

        $this->addWithoutWarning(touch(...));
    }

    public function testLetsTheProgramChooseItsRightsAgain(): void
    {
        $before = umask();

        new BackupFolder($this->path)->add('app.db', touch(...));

        self::assertSame($before, umask());
    }

    public function testLeavesNothingOfACopyThatIsRefused(): void
    {
        $refuse = static function (string $file): void {
            touch($file);

            throw new RuntimeException('The copy is damaged.');
        };

        try {
            new BackupFolder($this->path)->add('app.db', $refuse);
            self::fail('The copy is not refused.');
        } catch (RuntimeException $refusal) {
            self::assertSame('The copy is damaged.', $refusal->getMessage());
            self::assertSame([], glob("{$this->path}/*"));
        }
    }

    public function testRefusesACopyThatDisappeared(): void
    {
        $this->expectExceptionObject(new RuntimeException("{$this->path}/app.db cannot be written."));

        $this->addWithoutWarning(static function (string $file): void {
            touch($file);
            unlink($file);
        });
    }

    public function testErasesACopyOnce(): void
    {
        $folder = new BackupFolder($this->path);
        $folder->add('app.db', touch(...));

        $folder->remove('app.db');
        $folder->remove('app.db');

        self::assertFalse($folder->has('app.db'));
    }

    /** @param Closure(string): mixed $write */
    private function addWithoutWarning(Closure $write): void
    {
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            new BackupFolder($this->path)->add('app.db', $write);
        } finally {
            restore_error_handler();
        }
    }
}
