<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use LogicException;
use Orbel\Database\DatabaseException;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\TakenException;
use Orbel\Validation\ValidationException;
use PDOException;

/**
 * The rows of a model in its SQL table, whose migration gives them an integer `id`, or a text such as a UUID when the
 * model says `public string $id`. An unknown id is a {@see NotFoundException}, which the API answers with `404`, and
 * the taken value of a {@see Unique} field a {@see TakenException}, answered with `422`: the code that calls a table
 * has neither to check.
 *
 * The values to store or to filter by are an array, or the params of a request, which are the list of their fields.
 *
 * @template T of object
 */
final readonly class Table
{
    /**
     * @param Hydrator<T> $hydrator
     *
     * @internal {@see Tables::of()} gives a table
     */
    public function __construct(private Rows $rows, private Hydrator $hydrator) {}

    /**
     * One page of the rows with these values, in the order of `sort`, a field with `-` first for descending:
     * `paginate($page, ['user_id' => 3, 'sort' => '-id'])`. A value that is null filters nothing. Rows with the same
     * value follow their id, so the pages never repeat nor skip one. `sort` is always the order: a column of this name
     * cannot be a filter.
     *
     * @param iterable<string, mixed> $query
     *
     * @return Page<T>
     *
     * @throws ValidationException when `sort` names no column, which the API answers with `422`
     */
    public function paginate(PageRequest $page, iterable $query = []): Page
    {
        $where = array_filter(Values::of($query), static fn(mixed $value): bool => $value !== null);
        $sort = is_string($where['sort'] ?? null) ? $where['sort'] : 'id';
        unset($where['sort']);
        $rows = array_map($this->hydrator->hydrate(...), $this->sorted($where, $sort, $page));

        return new Page($rows, $this->rows->count($where), $page);
    }

    /**
     * The client chooses the order: a column that is not there is its mistake, unless the model has the field.
     *
     * @param array<string, mixed> $where
     *
     * @return list<array<string, mixed>>
     */
    private function sorted(array $where, string $sort, PageRequest $page): array
    {
        try {
            return $this->rows->page($where, $sort, $page);
        } catch (DatabaseException|PDOException $error) {
            $isOwn = $this->hydrator->hasField(ltrim($sort, '-')) || !Refusal::isUnknownColumn($error);

            throw $isOwn ? $error : new ValidationException(['sort' => ['The sort field names no field of the list.']]);
        }
    }

    /**
     * The row of the id.
     *
     * @return T
     *
     * @throws NotFoundException when there is none
     */
    public function find(int|string $id): object
    {
        return $this->hydrator->hydrate($this->row($id));
    }

    /**
     * The first row with these values, by id, or null: `first(['email' => $email])`.
     *
     * @param array<string, mixed> $values
     *
     * @return T|null
     */
    public function first(array $values): ?object
    {
        $row = $this->rows->first(Values::of($values));

        return $row === null ? null : $this->hydrator->hydrate($row);
    }

    /**
     * The rows of the ids that exist, by id, in one read: the authors of a page of books.
     *
     * @template K of int|string
     *
     * @param list<K> $ids
     *
     * @return array<K, T>
     */
    public function findMany(array $ids): array
    {
        $known = array_filter($ids, fn(int|string $id): bool => is_string($id) === $this->hydrator->hasTextId);
        $rows = $known === [] ? [] : $this->rows->withIds(array_values($known));

        /** @var array<K, T> */
        return array_column(array_map($this->withId(...), $rows), 1, 0);
    }

    /**
     * Stores a new row, and gives it with its id. The table sets a field that is not given, such as
     * `active BOOLEAN NOT NULL DEFAULT TRUE`. The table numbers the rows: an `id` is stored only when that of the model
     * is a text, such as the UUID that its domain gave it.
     *
     * @param iterable<string, mixed> $values
     *
     * @return T
     *
     * @throws TakenException when another row has the value of a unique field
     */
    public function create(iterable $values): object
    {
        $row = Values::of($values);
        $row = $this->hydrator->hasTextId ? $this->identified($row) : array_diff_key($row, ['id' => true]);

        return $this->write(function () use ($row): object {
            $this->refuseTaken($row);

            return $this->find($this->rows->insert($row));
        });
    }

    /**
     * Changes the fields given and keeps the others, once `$check` accepts what is stored.
     *
     * @param iterable<string, mixed> $values
     * @param (Closure(T): mixed)|null $check throws to refuse, such as a {@see \Orbel\Http\Precondition}
     *
     * @return T
     *
     * @throws NotFoundException|TakenException
     */
    public function update(int|string $id, iterable $values, ?Closure $check = null): object
    {
        return $this->change($id, static fn(): iterable => $values, $check);
    }

    /**
     * Applies a rule of the model as one step: it gets the stored row, and gives the fields to change or throws to
     * refuse. Of two requests at once, the second gets what the first stored. `$check` runs
     * before the rule, on the same row.
     *
     * @param Closure(T): iterable<string, mixed> $rule
     * @param (Closure(T): mixed)|null $check throws to refuse, such as a {@see \Orbel\Http\Precondition}
     *
     * @return T
     *
     * @throws NotFoundException|TakenException
     */
    public function change(int|string $id, Closure $rule, ?Closure $check = null): object
    {
        return $this->write(function () use ($id, $rule, $check): object {
            $row = array_diff_key(Values::of($rule($this->accepted($id, $check))), ['id' => true]);
            $this->refuseTaken($row, $id);
            $this->rows->update($id, $row);

            // Held again: MySQL would read the row as it was at the start of the transaction, before another change.
            return $this->accepted($id, null);
        });
    }

    /**
     * Removes the row, once `$check` accepts it.
     *
     * @param (Closure(T): mixed)|null $check throws to refuse, such as a {@see \Orbel\Http\Precondition}
     *
     * @throws NotFoundException when there is none
     */
    public function delete(int|string $id, ?Closure $check = null): void
    {
        $this->write(function () use ($id, $check): null {
            $this->accepted($id, $check, Hold::Delete);
            $this->rows->delete($id);

            return null;
        });
    }

    /**
     * The row of the id, once `$check` accepts it: no other request changes it before the end of the transaction.
     *
     * @param (Closure(T): mixed)|null $check
     *
     * @return T
     */
    private function accepted(int|string $id, ?Closure $check, Hold $hold = Hold::Change): object
    {
        $stored = $this->hydrator->hydrate($this->row($id, $hold));

        if ($check !== null) {
            $check($stored);
        }

        return $stored;
    }

    /**
     * No row has an id of the other type: MySQL would compare `1abc` with 1, and PostgreSQL refuse to.
     *
     * @return array<string, mixed>
     */
    private function row(int|string $id, ?Hold $hold = null): array
    {
        $row = is_string($id) === $this->hydrator->hasTextId ? $this->rows->first(['id' => $id], $hold) : null;

        return $row ?? throw new NotFoundException(sprintf('Nothing in %s has the id %s.', $this->rows->table, $id));
    }

    /**
     * Runs a write in a transaction. A unique value that the table refuses was written by another request in the
     * meantime: the second run finds its row, and names the field.
     *
     * @template R
     *
     * @param Closure(): R $write
     *
     * @return R
     */
    private function write(Closure $write, bool $isRetry = false): mixed
    {
        try {
            return $this->rows->database->transaction($write);
        } catch (PDOException $error) {
            $isRace = !$isRetry && Refusal::isTaken($error) && !$this->rows->database->inTransaction();

            return $isRace ? $this->write($write, true) : throw Refusal::of($error);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws TakenException when another row than `$id` has the value of a unique field
     */
    private function refuseTaken(array $row, int|string|null $id = null): void
    {
        $unique = array_intersect_key($row, array_flip(['id', ...$this->hydrator->unique]));
        $isTaken = fn(mixed $value, string $field): bool => $this->rows->hasTaken($field, $value, $id);
        $taken = array_find_key($unique, $isTaken);

        if ($taken !== null) {
            throw new TakenException($taken);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when it has no id
     */
    private function identified(array $row): array
    {
        return isset($row['id']) ? $row : throw new LogicException(sprintf(
            "The id of %s is a text, which the table does not number: give it, create(['id' => ...]).",
            $this->rows->table,
        ));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{mixed, T}
     */
    private function withId(array $row): array
    {
        return [$row['id'] ?? null, $this->hydrator->hydrate($row)];
    }
}
