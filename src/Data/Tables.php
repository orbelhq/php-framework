<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Database\Database;
use ReflectionClass;

/**
 * The tables of the database, by their model. A service opens its own:
 *
 * ```php
 * // @var Table<User>
 * private Table $users;
 *
 * public function __construct(Tables $tables)
 * {
 *     $this->users = $tables->of(User::class);
 * }
 * ```
 */
final class Tables
{
    /** @var array<string, Hydrator<covariant object>> the fields of each model, read once by a worker */
    private array $hydrators = [];

    private ?self $replica = null;

    public function __construct(public readonly Database $database) {}

    /**
     * The table of a model, named after it: `User` is stored in `users`, `OrderLine` in `order_lines`.
     *
     * @template T of object
     *
     * @param class-string<T> $model
     *
     * @return Table<T>
     */
    public function of(string $model): Table
    {
        /** @var Hydrator<T> $hydrator */
        $hydrator = $this->hydrators[$model] ??= new Hydrator($model);

        $rows = new Rows($this->database, Plural::table(new ReflectionClass($model)->getShortName()));

        return new Table($rows, $hydrator);
    }

    /**
     * The same tables, read in the replica of `DATABASE_READ_URL`, or in the same database without that setting. It is
     * for the reads that may miss the last changes, such as a list or a report, and refuses every write:
     *
     * ```php
     * $this->reports = $tables->replica()->of(Report::class);
     * ```
     */
    public function replica(): self
    {
        return $this->replica ??= new self($this->database->replica());
    }
}
