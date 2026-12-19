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
    private array $counts = [];

    public function __construct(private readonly Storage $storage, private readonly Fake $fake = new Fake()) {}

    /**
     * `$seed->table('users', 10, fn(Fake $fake): array => ['name' => $fake->name()])`
     *
     * @param Closure(Fake, int): array<string, mixed> $row receives the fake values and the number of the row, from 1
     */
    public function table(string $name, int $count, Closure $row): void
    {
        $table = $this->storage->table($name);

        for ($number = 1; $number <= $count; $number++) {
            $table->insert($row($this->fake, $number));
        }

        $this->counts[$name] = ($this->counts[$name] ?? 0) + max(0, $count);
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        return $this->counts;
    }
}
