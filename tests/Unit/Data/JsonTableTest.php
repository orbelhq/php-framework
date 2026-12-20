<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Http\Page;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonTableTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-table-' . bin2hex(random_bytes(4)) . '/rows.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
            rmdir(dirname($this->file));
        }
    }

    #[Test]
    public function itInsertsFindsAndDeletesRows(): void
    {
        $table = new JsonTable($this->file);

        self::assertSame(['id' => 1, 'name' => 'Ada'], $table->insert(['name' => 'Ada']));
        self::assertSame(['id' => 2, 'name' => 'Linus'], $table->insert(['id' => 9, 'name' => 'Linus']));
        self::assertSame(['id' => 2, 'name' => 'Linus'], $table->find(2));
        self::assertTrue($table->delete(2));
        self::assertFalse($table->delete(2));
        self::assertNull($table->find(2));
        self::assertSame([], $table->findMany([2]));
        self::assertSame(1, $table->paginate(new Page(1, 20))->total);
        // A deleted id is never given again, as with an auto-increment key in SQL.
        self::assertSame(['id' => 3, 'name' => 'Grace'], $table->insert(['name' => 'Grace']));
    }

    #[Test]
    public function itStartsEmptyWithoutAFile(): void
    {
        $table = new JsonTable($this->file);

        self::assertNull($table->find(1));
    }
}
