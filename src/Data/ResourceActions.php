<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\Page;
use Orbel\Domain\Paginated;
use Orbel\Http\Input;

/**
 * The five actions behind `$router->resource()`. Each one is a route handler that works on the
 * resource's table; rows come back with their `id` and the types of the rules.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResourceActions
{
    /**
     * @param Closure(array<array-key, mixed>): array<array-key, mixed> $typed gives the values of a stored row the
     *     types of the rules, the same ones whatever the storage
     */
    public function __construct(private string $table, private Closure $typed) {}

    public function index(): Closure
    {
        return fn(Storage $storage, Page $page, Input $input): Paginated => $storage->table($this->table)
            ->paginate($page, $input->all())->map($this->typed);
    }

    public function show(): Closure
    {
        return fn(Storage $storage, int $id): array => $this->row($storage->table($this->table)->find($id), $id);
    }

    public function store(): Closure
    {
        return fn(Storage $storage, Input $input): array => ($this->typed)(
            $storage->table($this->table)->insert($input->all()),
        );
    }

    public function update(): Closure
    {
        return fn(Storage $storage, int $id, Input $input): array => $this->row(
            $storage->table($this->table)->update($id, $input->all()),
            $id,
        );
    }

    public function destroy(): Closure
    {
        return fn(Storage $storage, int $id): null => $storage->table($this->table)->delete($id)
            ? null
            : throw $this->notFound($id);
    }

    /**
     * @param array<array-key, mixed>|null $row
     *
     * @return array<array-key, mixed>
     *
     * @throws NotFoundException when the table holds no such row
     */
    private function row(?array $row, int $id): array
    {
        return $row === null ? throw $this->notFound($id) : ($this->typed)($row);
    }

    private function notFound(int $id): NotFoundException
    {
        return new NotFoundException(sprintf('No item %d in %s.', $id, $this->table));
    }
}
