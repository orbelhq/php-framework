<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Application\Page;
use Orbel\Application\PageRequest;
use Orbel\Application\View;
use Orbel\Persistence\Aggregate\Hydrator;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Mapping\Mapping;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Persistence\Statement\OrderByClause;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Persistence\Statement\SelectClause;
use Orbel\Persistence\Statement\Statement;

final readonly class PageReader
{
    /** @internal */
    public function __construct(
        private Source $source,
        private Engine $engine,
        private Mappings $mappings,
        private PageRequest $page,
    ) {}

    /**
     * The text begins with FROM, or with SELECT when it joins several tables. It can end with one column to sort by.
     *
     * @template T of View
     * @param class-string<T> $view
     * @param literal-string $sql
     * @return Page<T>
     */
    public function of(string $view, string $sql, mixed ...$values): Page
    {
        $mapping = $this->mappings->of($view);
        $order = OrderByClause::in($sql);
        $rows = $this->rows($mapping, $order, array_values($values));
        $emptyLine = 'SELECT id FROM ' . self::source($mapping, $order) . " WHERE {$order->column} IS NULL LIMIT 1";

        if ($this->losesALine($order, $rows, Statement::of($emptyLine, array_values($values)))) {
            throw $mapping->emptyOrder($order->column);
        }

        $shown = array_slice($rows, 0, $this->page->limit);
        $items = new Hydrator($this->source, $mapping)->views($view, $shown);
        $last = count($rows) > count($shown) ? array_last($shown) : null;

        return new Page($items, $last === null ? null : PageCursor::at($last, $order)->text());
    }

    /**
     * One line more than the page says whether another one follows.
     *
     * @param list<mixed> $values
     * @return list<Row>
     */
    private function rows(Mapping $mapping, OrderByClause $order, array $values): array
    {
        $mapping->refuseEmptyOrder($order->column);
        $cursor = $this->page->cursor === '' ? null : PageCursor::read($this->page->cursor, $order);
        $after = $cursor === null ? null : $this->engine->after($order->column, $order->side(), $cursor);
        // The conditions of the project stay inside: an OR does not go around the page.
        $source = self::source($mapping, $order);
        $where = $after === null ? '' : "WHERE {$after->sql} ";
        $columns = SelectClause::columns($mapping, 'id', $order->column);
        $sql = "SELECT {$columns} FROM {$source} {$where}ORDER BY {$order->sql()} LIMIT ?";

        try {
            $all = [...$values, ...($after->values ?? []), $this->page->limit + 1];

            return $this->source->rows(Statement::of($sql, $all));
        } catch (DatabaseError $error) {
            throw $cursor !== null && $error->failure === Failure::WrongValue ? new InvalidCursor() : $error;
        }
    }

    private static function source(Mapping $mapping, OrderByClause $order): string
    {
        return '(' . SelectClause::of($mapping, $order->source, 'id', $order->column) . "\n) page_lines";
    }

    /**
     * The view does not always show this column, so only the lines say that it can be empty. After a cursor, the
     * database leaves them out: the last page looks for one.
     *
     * @param list<Row> $rows
     */
    private function losesALine(OrderByClause $order, array $rows, Statement $emptyLine): bool
    {
        $isEmpty = static fn(Row $row): bool => $row->isEmpty($order->column);
        $isLast = $this->page->cursor !== '' && count($rows) <= $this->page->limit;

        return array_any($rows, $isEmpty)
            || $isLast && $order->column !== 'id' && $this->source->rows($emptyLine) !== [];
    }
}
