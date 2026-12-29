<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Application\PageRequest;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Mapping\Mappings;

final readonly class Reads
{
    /** @internal */
    public function __construct(private Source $source, private Engine $engine, private Mappings $mappings) {}

    /**
     * `get(OrderView::class, 'FROM orders WHERE id = ?', $orderId)`: the core names the columns.
     *
     * @template T of object
     * @param class-string<T> $view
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
     * @return list<T>
     */
    public function list(string $view, string $sql, mixed ...$values): array
    {
        $mapping = $this->mappings->of($view);
        $rows = $this->rows(SelectClause::of($mapping, $sql), ...$values);

        return new Hydrator($this->source, $mapping)->views($view, $rows);
    }

    /** `page($input->page)->of(OrderView::class, 'FROM orders WHERE customer_id = ?', $input->customerId)`. */
    public function page(PageRequest $page): PageReader
    {
        return new PageReader($this->source, $this->engine, $this->mappings, $page);
    }

    /**
     * For what is not a view, such as a sum.
     *
     * @return list<Row>
     */
    public function rows(string $sql, mixed ...$values): array
    {
        return $this->source->rows(Statement::of($sql, array_values($values)));
    }
}
