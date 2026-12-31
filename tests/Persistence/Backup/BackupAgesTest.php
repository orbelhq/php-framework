<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Backup;

use Orbel\Persistence\Backup\BackupAges;
use Orbel\Persistence\Backup\BackupFolder;
use Orbel\Tests\Clock\MovingClock;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** It is 29 December 2026, 10:00:00. */
final class BackupAgesTest extends TestCase
{
    private const string RECENT_PART = 'app-20261229-093000.db.a1b2c3d4.part';

    private string $path = '';

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/backups_' . bin2hex(random_bytes(6));
    }

    /** @param list<string> $names */
    #[TestWith([[], true], 'no copy')]
    #[TestWith([['app-20261228-100000.db'], true], 'one of 24 hours')]
    #[TestWith([['app-20261228-100001.db'], false], 'one of a second less')]
    #[TestWith([['app-20261229-090000.db', 'app-20261220-090000.db'], false], 'a recent one and an old one')]
    #[TestWith([['app-20261229-090000.db.a1b2c3d4.part'], true], 'one that was not finished')]
    #[TestWith([['app-20261229-090000.sql'], true], 'one of another kind of database')]
    #[TestWith([['app-20270101-090000.db'], true], 'one of tomorrow')]
    #[TestWith([['notes.txt', 'app-today.db'], true], 'other files')]
    public function testSaysWhenABackupIsDue(array $names, bool $isDue): void
    {
        self::assertSame($isDue, $this->with($names)->isBackupDue());
    }

    /** @param list<string> $left */
    #[TestWith(['app-20261227-100000.db', ['app-20261229-090000.db']], 'a copy of two days')]
    #[TestWith(['app-20261228-100000.db.a1b2c3d4.part', ['app-20261229-090000.db']], 'one not finished in a day')]
    #[TestWith([self::RECENT_PART, ['app-20261229-090000.db', self::RECENT_PART]], 'one that may still be written')]
    #[TestWith(['app-20261227-100001.db', ['app-20261227-100001.db', 'app-20261229-090000.db']], 'a second less')]
    #[TestWith(['app-20200101-090000.sql', ['app-20200101-090000.sql', 'app-20261229-090000.db']], 'another kind')]
    #[TestWith(['notes.txt', ['app-20261229-090000.db', 'notes.txt']], 'another file')]
    public function testErasesWhatIsOlderThanTwoDays(string $name, array $left): void
    {
        $this->with(['app-20261229-090000.db', $name])->eraseOlderThan(days: 2);

        self::assertSame($left, $this->names());
    }

    public function testKeepsTheLastCopyWhateverItsAge(): void
    {
        $this->with(['app-20200101-090000.db', 'app-20200102-090000.db'])->eraseOlderThan(days: 2);

        self::assertSame(['app-20200102-090000.db'], $this->names());
    }

    /** @param list<string> $names */
    private function with(array $names): BackupAges
    {
        $folder = new BackupFolder($this->path);

        foreach ($names as $name) {
            $folder->add($name, touch(...));
        }

        return new BackupAges($folder, new WrittenBackup(static fn(): bool => true), new MovingClock());
    }

    /** @return list<string> */
    private function names(): array
    {
        return array_values(array_diff(new BackupFolder($this->path)->names(), ['.', '..']));
    }
}
