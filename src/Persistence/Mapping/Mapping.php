<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use LogicException;
use Orbel\Decimal\InvalidDecimal;
use Orbel\Domain\Error\DomainError;
use Orbel\Persistence\Row;
use Orbel\Persistence\Search;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use UnexpectedValueException;
use ValueError;

/** @internal */
final readonly class Mapping
{
    /** @var non-empty-list<string> */
    public array $columns;

    private ?ReflectionMethod $constructor;

    /** @var array<string, ReflectionProperty> by field */
    private array $properties;

    /**
     * @param ReflectionClass<covariant object> $class
     * @param non-empty-array<string, FieldMapping> $parts by field
     * @param array<string, ListMapping> $lists by field
     */
    public function __construct(private ReflectionClass $class, private array $parts, public array $lists = [])
    {
        $columns = array_map(static fn(FieldMapping $part): array => $part->columns(), array_values($parts));
        $this->columns = array_merge(...$columns);
        $this->constructor = $class->getConstructor();
        $this->properties = array_column($class->getProperties(), null, 'name');
    }

    public function refuseColumns(string ...$kept): void
    {
        $twice = array_diff_assoc($this->columns, array_unique($this->columns));
        $wrong = array_first([...$twice, ...array_intersect($this->columns, $kept)]);

        if ($wrong !== null) {
            throw new LogicException(
                "{$this->class->getName()} has two uses for the column {$wrong}. Give its field another name (D1).",
            );
        }
    }

    /** An entity is followed by its identifier, and a value is replaced. */
    public function isEntity(): bool
    {
        return ($this->parts['id'] ?? null)?->isIdentifier() === true;
    }

    public function isOptional(string $column): bool
    {
        return array_any($this->parts, static fn(FieldMapping $part): bool => $part->isOptional($column));
    }

    /** The databases do not put an empty value at the same place, and no line comes after it. */
    public function refuseEmptyOrder(string $column): void
    {
        if ($this->isOptional($column)) {
            throw $this->emptyOrder($column);
        }
    }

    public function emptyOrder(string $column): LogicException
    {
        return new LogicException("A page of {$this->class->getName()} follows {$column}, which can be empty (H5).");
    }

    /**
     * The class refuses a wrong value when it is read too: a table changed by hand does not bring it in.
     *
     * @param array<string, list<object>> $lists by field
     */
    public function build(Row $row, array $lists = []): object
    {
        $object = $this->class->newInstanceWithoutConstructor();

        try {
            $values = array_map(static fn(FieldMapping $part): mixed => $part->read($row), $this->parts);
            $this->constructor?->invokeArgs($object, [...$values, ...$lists]);
        } catch (DomainError|InvalidDecimal|ValueError $refusal) {
            throw new UnexpectedValueException(
                "The database holds a value that {$this->class->getName()} refuses.",
                previous: $refusal,
            );
        }

        return $object;
    }

    /** @return array<string, bool|int|string|null> by column, without the lists */
    public function write(object $object): array
    {
        $columns = [];

        foreach ($this->parts as $field => $part) {
            $columns += $part->write($this->value($object, $field));
        }

        return $columns;
    }

    /** @return array<string, bool|int|string|null> by column */
    public function writeNothing(): array
    {
        $columns = array_map(static fn(FieldMapping $part): array => $part->write(null), array_values($this->parts));

        return array_merge(...$columns);
    }

    /** @return array<string, list<array<string, bool|int|string|null>>> by field */
    public function writeLists(object $object): array
    {
        $lists = [];

        foreach ($this->lists as $field => $list) {
            $items = array_filter((array) $this->value($object, $field), is_object(...));
            $lists[$field] = array_map($list->item->write(...), array_values($items));
        }

        return $lists;
    }

    /** @return list<string> the identifiers of the files that it names, in its lists too */
    public function files(object $object): array
    {
        $files = [];

        foreach ($this->parts as $field => $part) {
            array_push($files, ...$part->files($this->value($object, $field)));
        }

        foreach ($this->lists as $field => $list) {
            $items = array_filter((array) $this->value($object, $field), is_object(...));
            array_push($files, ...array_merge(...array_map($list->item->files(...), array_values($items))));
        }

        return $files;
    }

    /**
     * @param list<string> $fields
     * @return array<string, ?string> by column
     */
    public function writeSearched(object $object, array $fields): array
    {
        $columns = [];

        foreach ($fields as $field) {
            $written = ($this->parts[$field] ?? null)?->write($this->value($object, $field)) ?? [];
            $text = array_first($written);

            if (count($written) !== 1 || is_int($text) || is_bool($text)) {
                throw new LogicException(
                    "searchable: ['{$field}'] names a field of {$this->class->getName()} that holds one text (D9).",
                );
            }

            $columns[array_key_first($written) . '_search'] = $text === null ? null : Search::plain($text);
        }

        return $columns;
    }

    private function value(object $object, string $field): mixed
    {
        $property = $this->properties[$field] ?? throw new LogicException("The core did not read the field {$field}.");

        return $property->getValue($object);
    }
}
