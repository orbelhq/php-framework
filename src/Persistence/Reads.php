<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Application\PageRequest;
use Orbel\Domain\Identifier;
use Orbel\Persistence\Aggregate\Hydrator;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Statement\SelectClause;
use Orbel\Persistence\Statement\Statement;

final readonly class Reads
{
    /** @internal how many identifiers `ids()` promises. It gives one more when there are others. */
    public const int MOST_IDENTIFIERS = 100_000;

    /** @internal */
    public function __construct(private Source $source, private Engine $engine, private Mappings $mappings) {}

    /**
     * `get(OrderView::class, 'FROM orders WHERE id = ?', $orderId)`: the core names the columns.
     *
     * @template T of object
     * @param class-string<T> $view
     * @param literal-string $sql
     * @return T
     * @throws NotFound
     */
    public function get(string $view, string $sql, mixed ...$values): object
    {
        return $this->list($view, $sql, ...$values)[0] ?? throw NotFound::of($view);
    }

    /**
     * @template T of object
     * @param class-string<T> $view
     * @param literal-string $sql
     * @return list<T>
     */
    public function list(string $view, string $sql, mixed ...$values): array
    {
        $mapping = $this->mappings->of($view);
        $rows = $this->found(SelectClause::of($mapping, $sql), $values);

        return new Hydrator($this->source, $mapping)->views($view, $rows);
    }

    /** `page($input->page)->of(OrderView::class, 'FROM orders WHERE customer_id = ?', $input->customerId)`. */
    public function page(PageRequest $page): PageReader
    {
        return new PageReader($this->source, $this->engine, $this->mappings, $page);
    }

    /**
     * For `Schedule::…->each(…)`: `ids(ReceiptId::class, 'FROM receipts WHERE archived_at IS NULL')`, the oldest first.
     *
     * @template T of Identifier
     * @param class-string<T> $identifier
     * @param literal-string $sql
     * @return list<T>
     */
    public function ids(string $identifier, string $sql, mixed ...$values): array
    {
        $rows = $this->rows("SELECT id {$sql} ORDER BY id LIMIT " . (self::MOST_IDENTIFIERS + 1), ...$values);

        return array_map(static fn(Row $row): Identifier => new $identifier($row->text('id')), $rows);
    }

    /**
     * For what is not a view, such as a sum.
     *
     * @param literal-string $sql
     * @return list<Row>
     */
    public function rows(string $sql, mixed ...$values): array
    {
        return $this->found($sql, $values);
    }

    /**
     * @param array<mixed> $values
     * @return list<Row>
     */
    private function found(string $sql, array $values): array
    {
        return $this->source->rows(Statement::of($sql, array_values($values)));
    }
}
