<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use Psr\Http\Message\ResponseInterface;

/**
 * The five actions behind `$router->resource()`. Each one is a route handler that works on the
 * resource's table; rows come back as they are stored, with their `id`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ResourceActions
{
    public function __construct(private string $table) {}

    public function index(): Closure
    {
        return fn(Storage $storage, Page $page, Input $input): Paginated => $storage->table($this->table)
            ->paginate($page, $input->all());
    }

    public function show(): Closure
    {
        return fn(Storage $storage, int $id): array => $storage->table($this->table)->find($id)
            ?? throw $this->notFound($id);
    }

    public function store(): Closure
    {
        return fn(Storage $storage, Input $input): ResponseInterface => Json::created(
            $storage->table($this->table)->insert($input->all()),
        );
    }

    public function update(): Closure
    {
        return fn(Storage $storage, int $id, Input $input): array => $storage->table($this->table)
            ->update($id, $input->all()) ?? throw $this->notFound($id);
    }

    public function destroy(): Closure
    {
        return fn(Storage $storage, int $id): null => $storage->table($this->table)->delete($id)
            ? null
            : throw $this->notFound($id);
    }

    private function notFound(int $id): HttpException
    {
        return new HttpException(404, sprintf('No item %d in %s.', $id, $this->table));
    }
}
