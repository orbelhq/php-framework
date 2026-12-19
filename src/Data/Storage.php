<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;

/**
 * Where resources and repositories keep their rows. By default each table is a JSON file in `data/`:
 * `users` is `data/users.json`. With `ORBEL_STORAGE=database`, it is the SQL table `users`.
 */
final readonly class Storage
{
    /**
     * @param (Closure(): Database)|null $database the SQL database, null to use JSON files
     */
    public function __construct(private string $path, private ?Closure $database = null) {}

    public function table(string $name): Table
    {
        if ($this->database !== null) {
            return new SqlTable(($this->database)(), $name);
        }

        return new JsonTable(sprintf('%s/data/%s.json', $this->path, $name));
    }
}
