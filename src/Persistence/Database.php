<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use LogicException;
use Orbel\Domain\AggregateRoot;
use Orbel\Persistence\Aggregate\AggregateFiles;
use Orbel\Persistence\Aggregate\AggregateWriter;
use Orbel\Persistence\Aggregate\Hydrator;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Aggregate\RecordedEvents;
use Orbel\Persistence\Aggregate\Snapshot;
use Orbel\Persistence\Aggregate\UniqueKey;
use Orbel\Persistence\Mapping\Mapping;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Statement\SelectClause;
use Orbel\Persistence\Transaction\Transaction;
use ReflectionProperty;
use WeakMap;

final readonly class Database
{
    /** @var WeakMap<AggregateRoot, Snapshot> what the database holds of each one, for as long as the action keeps it */
    private WeakMap $stored;

    private ReflectionProperty $version;

    private RecordedEvents $events;

    /** @internal */
    public function __construct(
        private Transaction $transaction,
        private Mappings $mappings,
        Outbox $outbox,
        private AggregateFiles $files,
    ) {
        $this->stored = new WeakMap();
        $this->events = new RecordedEvents($transaction, $outbox);
        $this->version = new ReflectionProperty(AggregateRoot::class, 'version');
    }

    /**
     * `get(Order::class, 'FROM orders WHERE id = ?', $id)`: the core names the columns, and the others wait.
     *
     * @template T of AggregateRoot
     * @param class-string<T> $class
     * @param literal-string $sql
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
     * @param literal-string $table
     * @param list<string> $searchable the fields that people search as they type them
     */
    public function save(string $table, AggregateRoot $aggregate, array $searchable = []): void
    {
        $mapping = $this->mappings->of($aggregate::class);
        $now = self::written($mapping, $aggregate);
        $before = $this->stored[$aggregate] ?? null;
        $version = $aggregate->version();
        $this->transaction->registerChange("{$table} {$now->id}", $version);

        // An event alone moves the version too: its line is then held, so two events never take the same rank.
        if ($before === null || !$before->isSameAs($now) || $aggregate->recordedEvents() !== []) {
            $new = $now->with($mapping->writeSearched($aggregate, $searchable));
            $this->write(new AggregateWriter($this->transaction, $table, $mapping), $aggregate, $new);
            $this->files->follow($before->files ?? [], $now->files);
            $this->undoOnRollback($aggregate, $before);
            $this->remember($aggregate, $now, $before === null ? 1 : $version + 1);
        }

        $this->events->send("{$table} {$now->id}", $aggregate);
    }

    /** @param literal-string $table */
    public function remove(string $table, AggregateRoot $aggregate): void
    {
        $mapping = $this->mappings->of($aggregate::class);
        $stored = $this->stored[$aggregate] ?? null;

        if ($stored === null) {
            throw new LogicException($aggregate::class . ' is not stored, so it cannot be removed.');
        }

        $this->transaction->registerChange("{$table} {$stored->id}", $aggregate->version());
        new AggregateWriter($this->transaction, $table, $mapping)->remove($stored, $aggregate->version());
        $this->files->remove($stored->files);
        $this->undoOnRollback($aggregate, $stored);
        unset($this->stored[$aggregate]);
        $this->events->send("{$table} {$stored->id}", $aggregate);
    }

    /** Only one action at a time holds this name, until its transaction ends. The others wait 5 seconds at most. */
    public function lock(string $name): void
    {
        $this->transaction->lock($name);
    }

    private function write(AggregateWriter $writer, AggregateRoot $aggregate, Snapshot $new): void
    {
        $before = $this->stored[$aggregate] ?? null;

        try {
            $before === null ? $writer->add($new) : $writer->change($new, $before, $aggregate->version());
        } catch (DatabaseError $error) {
            throw UniqueKey::refusal($aggregate::class, $error->key) ?? $error;
        }
    }

    /** Otherwise an action that starts again would find nothing to store. */
    private function undoOnRollback(AggregateRoot $aggregate, ?Snapshot $before): void
    {
        $version = $aggregate->version();

        $this->transaction->onRollback(function () use ($aggregate, $before, $version): void {
            unset($this->stored[$aggregate]);
            $this->version->setValue($aggregate, $version);

            if ($before !== null) {
                $this->stored[$aggregate] = $before;
            }
        });
    }

    private function remember(AggregateRoot $aggregate, Snapshot $stored, int $version): void
    {
        $this->stored[$aggregate] = $stored;
        $this->version->setValue($aggregate, $version);
    }

    private static function written(Mapping $mapping, AggregateRoot $aggregate): Snapshot
    {
        $columns = $mapping->write($aggregate);
        $id = $columns['id'] ?? null;

        if (!is_string($id)) {
            throw new LogicException($aggregate::class . ' has a field $id, an identifier (C6).');
        }

        return new Snapshot($id, $columns, $mapping->writeLists($aggregate), $mapping->files($aggregate));
    }
}
