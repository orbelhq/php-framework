<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Persistence\Mapping\ListMapping;
use Orbel\Persistence\Mapping\Mapping;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;

/** @internal */
final readonly class Hydrator
{
    /** SQLite takes 32,766 values in one statement. */
    private const int MAX_IDS = 30_000;

    public function __construct(private Source $source, private Mapping $mapping) {}

    /**
     * @template T of object
     * @param class-string<T> $view
     * @param list<Row> $rows
     * @return list<T>
     */
    public function views(string $view, array $rows): array
    {
        return array_values(array_filter($this->build($rows), static fn(object $item): bool => $item instanceof $view));
    }

    /**
     * @param list<Row> $rows
     * @return list<object>
     */
    public function build(array $rows): array
    {
        $lists = $rows === [] ? [] : $this->lists($rows);

        return array_map(fn(Row $row): object => $this->mapping->build($row, self::itemsOf($row, $lists)), $rows);
    }

    /**
     * @param array<string, array<string, list<object>>> $lists
     * @return array<string, list<object>> by field
     */
    private static function itemsOf(Row $row, array $lists): array
    {
        return array_map(static fn(array $items): array => $items[$row->text('id')] ?? [], $lists);
    }

    /**
     * @param list<Row> $rows
     * @return array<string, array<string, list<object>>> by field, then by the identifier of the thing
     */
    private function lists(array $rows): array
    {
        if ($this->mapping->lists === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn(Row $row): string => $row->text('id'), $rows)));

        return array_map(fn(ListMapping $list): array => $this->items($list, $ids), $this->mapping->lists);
    }

    /**
     * @param list<string> $ids
     * @return array<string, list<object>> by the identifier of the thing
     */
    private function items(ListMapping $list, array $ids): array
    {
        $items = [];

        foreach (array_chunk($ids, self::MAX_IDS) as $some) {
            $items += $list->read($this->source, $list->of($some));
        }

        return $items;
    }
}
