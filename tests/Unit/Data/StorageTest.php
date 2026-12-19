<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Data\ModelException;
use Orbel\Data\SqlTable;
use Orbel\Data\Storage;
use Orbel\Foundation\Application;
use PHPUnit\Framework\TestCase;

final class StorageTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-storage-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project));
    }

    public function testTablesAreJsonFilesByDefault(): void
    {
        self::assertInstanceOf(JsonTable::class, $this->storage()->table('products'));
    }

    public function testTablesAreSqlWithTheDatabaseStorage(): void
    {
        file_put_contents($this->project . '/.env', "STORAGE_DRIVER=database\nDB_DATABASE=:memory:\n");

        self::assertInstanceOf(SqlTable::class, $this->storage()->table('products'));
    }

    public function testATableNameOutsideTheDataFolderIsRefused(): void
    {
        $this->expectException(ModelException::class);

        $this->storage()->table('../users');
    }

    private function storage(): Storage
    {
        return Application::create($this->project)->container()->make(Storage::class);
    }
}
