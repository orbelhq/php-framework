<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Http\Page;
use Orbel\Http\Paginated;

/**
 * A table of the SQL database, with an integer `id` primary key. Its migration creates it.
 */
final readonly class SqlTable implements Table
{
    /**
     * @throws DatabaseException when the name is not a valid table name
     */
    public function __construct(private Database $db, private string $name)
    {
        if (preg_match(Database::IDENTIFIER, $name) !== 1) {
            throw new DatabaseException(sprintf('"%s" is not a valid table name.', $name));
        }
    }

    public function find(int $id): ?array
    {
        return $this->db->find($this->name, $id);
    }

    public function page(Page $page): Paginated
    {
        return $this->db->paginate(sprintf('SELECT * FROM %s ORDER BY id', $this->name), [], $page);
    }

    public function insert(array $values): array
    {
        unset($values['id']);

        return $this->db->find($this->name, $this->db->insert($this->name, $values)) ?? ['id' => null, ...$values];
    }

    public function update(int $id, array $values): ?array
    {
        unset($values['id']);

        if ($values !== [] && $this->find($id) !== null) {
            $this->db->update($this->name, $id, $values);
        }

        return $this->find($id);
    }

    public function delete(int $id): bool
    {
        return $this->db->delete($this->name, $id);
    }
}
