<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;

/**
 * Fills tables with rows, through the storage of the application (JSON files or SQL): the `$seed` of the files of
 * `database/seeds`. A table that holds rows when the run first reaches it is left as it is, so a seed runs again
 * without adding its rows twice.
 */
final class Seeder
{
    /** @var array<string, int> rows inserted, per table */
    public private(set) array $counts = [];

    /**
     * @var list<string> the tables left as they are, since they held rows
     *
     * @internal `orbel db:seed` reads it: it is not part of the public API and may change in a minor release.
     */
    public array $skipped {
        get => array_keys(array_filter($this->empty, static fn(bool $empty): bool => !$empty));
    }

    /** @var array<string, bool> whether each table held no row when the run first reached it */
    private array $empty = [];

    public function __construct(private readonly Storage $storage, private readonly Fake $fake = new Fake()) {}

    /**
     * `$seed->table('users', 10, fn(Fake $fake): array => ['name' => $fake->name()])`
     *
     * Does nothing when the table held rows when the run first reached it.
     *
     * @param Closure(Fake, int): array<string, mixed> $row receives the fake values and the number of the row, from 1
     */
    public function table(string $name, int $count, Closure $row): void
    {
        if (!$this->isEmpty($name)) {
            return;
        }

        $this->fill($name, $count, $row);
    }

    /**
     * @param Closure(Fake, int): array<string, mixed> $row
     */
    private function fill(string $name, int $count, Closure $row): void
    {
        $numbers = $count > 0 ? range(1, $count) : [];
        $this->insert($name, array_map(fn(int $number): array => $row($this->fake, $number), $numbers));
        $this->counts[$name] = ($this->counts[$name] ?? 0) + max(0, $count);
    }

    /**
     * Whether the table held no row when the run first reached it: the rows of an earlier call of the run count as
     * none.
     */
    private function isEmpty(string $name): bool
    {
        return $this->empty[$name] ??= $this->storage->table($name)->firstRows(1) === [];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function insert(string $name, array $rows): void
    {
        if ($rows !== []) {
            $this->storage->table($name)->insertMany($rows);
        }
    }
}
