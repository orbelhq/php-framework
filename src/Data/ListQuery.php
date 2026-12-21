<?php

declare(strict_types=1);

namespace Orbel\Data;

/**
 * The query of a list, read by {@see Table::paginate()}: `sort` names the column, `-` first for descending, and
 * every other field is a filter on the column of its name.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ListQuery
{
    /** The column of the sort, `id` by default. */
    public string $column;

    public bool $descending;

    /** @var array<string, mixed> column => value that a row must hold */
    public array $filters;

    /**
     * @param array<string, mixed> $query
     */
    public function __construct(array $query)
    {
        $sort = $query['sort'] ?? null;
        $sort = is_string($sort) ? $sort : 'id';
        unset($query['sort']);
        $this->column = ltrim($sort, '-');
        $this->descending = str_starts_with($sort, '-');
        $this->filters = $query;
    }
}
