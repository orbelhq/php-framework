<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;

/**
 * Fills tables with rows, through the storage of the application (JSON files or SQL): the `$seed` of the files of
 * `database/seeds`.
 */
final class Seeder
{
    /** @var array<string, int> rows inserted, per table */
    public private(set) array $counts = [];

    public function __construct(private readonly Storage $storage, private readonly Fake $fake = new Fake()) {}

    /**
     * `$seed->table('users', 10, fn(Fake $fake): array => ['name' => $fake->name()])`
     *
     * @param Closure(Fake, int): array<string, mixed> $row receives the fake values and the number of the row, from 1
     */
    public function table(string $name, int $count, Closure $row): void
    {
        $numbers = $count > 0 ? range(1, $count) : [];
        $this->insert($name, array_map(fn(int $number): array => $row($this->fake, $number), $numbers));
        $this->counts[$name] = ($this->counts[$name] ?? 0) + max(0, $count);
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
