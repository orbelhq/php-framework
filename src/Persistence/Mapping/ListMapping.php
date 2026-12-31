<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;

/** @internal */
final readonly class ListMapping
{
    /** @param string $owner the column that holds the identifier of the thing */
    public function __construct(public string $table, public string $owner, public Mapping $item) {}

    /** @return array<string, list<object>> by owner */
    public function read(Source $source, Statement $owners): array
    {
        $items = [];

        foreach ($source->rows($owners) as $row) {
            $items[$row->text($this->owner)][] = $this->item->build($row);
        }

        return $items;
    }

    /** @param list<string> $ids */
    public function of(array $ids): Statement
    {
        $columns = implode(', ', [$this->owner, ...$this->item->columns]);

        $order = "ORDER BY {$this->owner}, position";

        return Statement::of("SELECT {$columns} FROM {$this->table} WHERE {$this->owner} IN (?) {$order}", [$ids]);
    }
}
