<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Orbel\Data\JsonTable;
use Orbel\Data\Table;

/**
 * A table stored in a temporary JSON file, for the validator rules that read one. Remove it after the test.
 */
final readonly class TableFile
{
    private string $path;

    private JsonTable $table;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(array $rows)
    {
        $this->path = sys_get_temp_dir() . '/orbel-table-' . bin2hex(random_bytes(4)) . '.json';
        $this->table = new JsonTable($this->path);
        $this->table->insertMany($rows);
    }

    /**
     * @return Closure(string): Table every name gives this table
     */
    public function tables(): Closure
    {
        $table = $this->table;

        return static fn(string $name): Table => $table;
    }

    public function remove(): void
    {
        unlink($this->path);
        unlink($this->path . '.lock');
    }
}
