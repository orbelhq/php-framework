<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Domain\Page;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\TestCase;

final class JsonTableFileTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-table-' . bin2hex(random_bytes(4)) . '/rows.json';
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove(dirname($this->file));
    }

    public function testAPageSkipsDeletedRowsAndSortsByAColumnDownwards(): void
    {
        $table = new JsonTable($this->file);

        foreach (['Grace', 'Mei', 'Ada', 'Linus'] as $name) {
            $table->insert(['name' => $name]);
        }

        $table->delete(1);
        $page = $table->paginate(new Page(1, 20), ['sort' => '-name']);

        self::assertSame(
            [['id' => 2, 'name' => 'Mei'], ['id' => 4, 'name' => 'Linus'], ['id' => 3, 'name' => 'Ada']],
            $page->records,
        );
        self::assertSame(3, $page->pages->total);
    }

    public function testTheFileKeepsTheLastDeletedIdOnlyInReadableJson(): void
    {
        $table = new JsonTable($this->file);

        foreach (['Mei', 'Ada', 'Grace'] as $name) {
            $table->insert(['name' => $name]);
        }

        $table->delete(1);
        $table->delete(3);

        self::assertSame(
            "{\n    \"2\": {\n        \"name\": \"Ada\"\n    },\n    \"3\": null\n}",
            file_get_contents($this->file),
        );
        self::assertSame(['id' => 4, 'name' => 'Linus'], $table->insert(['name' => 'Linus']));
    }

    public function testARowThatIsNotAnObjectIsIgnored(): void
    {
        mkdir(dirname($this->file));
        file_put_contents($this->file, '{"1": "text", "2": {"name": "Ada"}, "3": null}');
        $table = new JsonTable($this->file);

        self::assertSame([['id' => 2, 'name' => 'Ada']], $table->paginate(new Page(1, 20))->records);
        self::assertSame(['id' => 4, 'name' => 'Mei'], $table->insert(['name' => 'Mei']));
    }

    public function testAnEntryThatIsNoRowTakesNoId(): void
    {
        mkdir(dirname($this->file));
        file_put_contents($this->file, '{"1": {"name": "Ada"}, "2": "text"}');

        self::assertSame(['id' => 2, 'name' => 'Mei'], new JsonTable($this->file)->insert(['name' => 'Mei']));
    }
}
