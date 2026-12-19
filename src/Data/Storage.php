<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;

/**
 * Where resources and repositories keep their rows. By default each table is a JSON file in `data/`:
 * `users` is `data/users.json`. With `STORAGE_DRIVER=database`, it is the SQL table `users`.
 */
final readonly class Storage
{
    /**
     * @param (Closure(): Database)|null $database the SQL database, null to use JSON files
     */
    public function __construct(private string $path, private ?Closure $database = null) {}

    /**
     * @throws ModelException when the name is not a plain identifier, such as `../users`
     */
    public function table(string $name): Table
    {
        if (preg_match(Database::IDENTIFIER, $name) !== 1) {
            throw new ModelException(sprintf('"%s" is not a valid table name.', $name));
        }

        if ($this->database !== null) {
            return new SqlTable(($this->database)(), $name);
        }

        return new JsonTable(sprintf('%s/data/%s.json', $this->path, $name));
    }
}
