<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use LogicException;
use Orbel\Domain\AggregateRoot;
use Orbel\Persistence\Mapping\Mapping;
use Orbel\Persistence\Mapping\Mappings;
use ReflectionProperty;
use WeakMap;

final readonly class Database
{
    /** Two names can share a slot: they wait for each other. */
    private const int SLOTS = 1_024;

    /** @var WeakMap<AggregateRoot, Snapshot> what the database holds of each one, for as long as the action keeps it */
    private WeakMap $stored;

    /** @internal */
    public function __construct(private Transaction $transaction, private Mappings $mappings)
    {
        $this->stored = new WeakMap();
    }

    /**
     * `get(Order::class, 'FROM orders WHERE id = ?', $id)`: the core names the columns, and the others wait.
     *
     * @template T of AggregateRoot
     * @param class-string<T> $class
     * @return T
     * @throws NotFound
     */
    public function get(string $class, string $sql, mixed ...$values): AggregateRoot
    {
        $mapping = $this->mappings->of($class);
        $rows = $this->transaction->rowsForUpdate(SelectClause::of($mapping, $sql, 'version'), ...$values);
        $row = $rows[0] ?? throw NotFound::of($class);
        $aggregate = new Hydrator($this->transaction, $mapping)->views($class, [$row])[0] ?? throw NotFound::of($class);
        $this->remember($aggregate, self::written($mapping, $aggregate), $row->integer('version'));

        return $aggregate;
    }

    /**
     * `save('products', $product, searchable: ['name'])` also fills `name_search`, for `Search::contains()`.
     *
     * @param list<string> $searchable the fields that people search as they type them
     */
    public function save(string $table, AggregateRoot $aggregate, array $searchable = []): void
    {
        self::refuseEvents($aggregate);
        $mapping = $this->mappings->of($aggregate::class);
        $now = self::written($mapping, $aggregate);
        $before = $this->stored[$aggregate] ?? null;
        $version = $aggregate->version();
        $this->transaction->registerChange("{$table} {$now->id}", $version);

        if ($before !== null && $before->isSameAs($now)) {
            return;
        }

        $writer = new AggregateWriter($this->transaction, $table, $mapping);
        $new = $now->with($mapping->writeSearched($aggregate, $searchable));

        try {
            $before === null ? $writer->add($new) : $writer->change($new, $before, $version);
        } catch (DatabaseError $error) {
            throw UniqueKey::refusal($aggregate::class, $error->key) ?? $error;
        }

        $this->undoOnRollback($aggregate, $before);
        $this->remember($aggregate, $now, $before === null ? 1 : $version + 1);
    }

    public function remove(string $table, AggregateRoot $aggregate): void
    {
        $mapping = $this->mappings->of($aggregate::class);
        $stored = $this->stored[$aggregate] ?? null;

        if ($stored === null) {
            throw new LogicException($aggregate::class . ' is not stored, so it cannot be removed.');
        }

        $this->transaction->registerChange("{$table} {$stored->id}", $aggregate->version());
        new AggregateWriter($this->transaction, $table, $mapping)->remove($stored, $aggregate->version());
        $this->undoOnRollback($aggregate, $stored);
        unset($this->stored[$aggregate]);
    }

    /** Only one action at a time holds this name, until its transaction ends. The others wait 5 seconds at most. */
    public function lock(string $name): void
    {
        $slot = crc32($name) % self::SLOTS;

        if ($this->transaction->rowsForUpdate('SELECT slot FROM transaction_locks WHERE slot = ?', $slot) === []) {
            throw new LogicException("The table transaction_locks has no line {$slot}, so nothing is locked.");
        }
    }

    /** An event that nobody would receive is refused, rather than lost in silence. */
    private static function refuseEvents(AggregateRoot $aggregate): void
    {
        if ($aggregate->recordedEvents() !== []) {
            throw new LogicException(
                $aggregate::class . ' records an event, and this version does not send them (P7).',
            );
        }
    }

    /** Otherwise an action that starts again would find nothing to store. */
    private function undoOnRollback(AggregateRoot $aggregate, ?Snapshot $before): void
    {
        $version = $aggregate->version();

        $this->transaction->onRollback(function () use ($aggregate, $before, $version): void {
            unset($this->stored[$aggregate]);
            self::setVersion($aggregate, $version);

            if ($before !== null) {
                $this->stored[$aggregate] = $before;
            }
        });
    }

    private function remember(AggregateRoot $aggregate, Snapshot $stored, int $version): void
    {
        $this->stored[$aggregate] = $stored;
        self::setVersion($aggregate, $version);
    }

    private static function setVersion(AggregateRoot $aggregate, int $version): void
    {
        new ReflectionProperty(AggregateRoot::class, 'version')->setValue($aggregate, $version);
    }

    private static function written(Mapping $mapping, AggregateRoot $aggregate): Snapshot
    {
        $columns = $mapping->write($aggregate);
        $id = $columns['id'] ?? null;

        if (!is_string($id)) {
            throw new LogicException($aggregate::class . ' has a field $id, an identifier (C6).');
        }

        return new Snapshot($id, $columns, $mapping->writeLists($aggregate));
    }
}
