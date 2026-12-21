<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Filesystem\Folders;
use Orbel\Http\Page;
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

    public function testTheFileIsReadableJsonWithATombstoneForADeletedRow(): void
    {
        $table = new JsonTable($this->file);
        $table->insert(['name' => 'Ada']);
        $table->insert(['name' => 'Linus']);
        $table->delete(1);

        self::assertSame(
            "{\n    \"1\": null,\n    \"2\": {\n        \"name\": \"Linus\"\n    }\n}",
            file_get_contents($this->file),
        );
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
