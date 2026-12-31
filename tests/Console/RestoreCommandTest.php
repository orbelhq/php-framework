<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\Console\RestoreCommand;
use Orbel\Persistence\Backup\BackupFiles;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class RestoreCommandTest extends TestCase
{
    private string $folder = '';

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/copies_' . bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    public function testShowsTheCopiesWithoutAName(): void
    {
        touch("{$this->folder}/app-20261228-100000.db");
        touch("{$this->folder}/app-20261229-100000.db");

        self::assertSame([
            'app-20261229-100000.db',
            'app-20261228-100000.db',
            'Say which one, such as: restore app-20261229-100000.db (G6).',
        ], $this->said());
    }

    public function testSaysHowToMakeTheFirstCopy(): void
    {
        self::assertSame(['There is no copy yet. The word backup makes one (G5).'], $this->said());
    }

    /** @return list<string> */
    private function said(): array
    {
        $backup = TestDatabase::empty('sqlite:')->connection->engine->backup();
        $said = [];

        new RestoreCommand(new BackupFiles($backup, new BackupFolder($this->folder), new MovingClock()))->run(
            [],
            static function (string $line) use (&$said): void {
                $said[] = $line;
            },
        );

        return $said;
    }
}
