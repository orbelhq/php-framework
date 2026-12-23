<?php

declare(strict_types=1);

namespace Orbel\Console;

/**
 * The SQL that creates the table of a resource, in the words of the database of the project.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class TableSql
{
    private const array IDS = [
        'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
        'pgsql' => 'BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY',
        'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
    ];

    /** A date with its time. */
    private const array TIMES = ['sqlite' => 'TEXT', 'pgsql' => 'TIMESTAMPTZ', 'mysql' => 'DATETIME(3)'];

    private const array TYPES = [
        'int' => 'BIGINT', 'float' => 'DOUBLE PRECISION', 'bool' => 'BOOLEAN', 'array' => 'JSON',
        'date' => 'DATE', 'uuid' => 'CHAR(36)',
    ];

    /** The longest text that MySQL indexes whole: a longer one, or one without a bound, is a `TEXT`. */
    private const int INDEXED = 255;

    /**
     * @param string $driver the name of its PDO driver
     */
    public function __construct(private string $driver) {}

    /**
     * @param list<Property> $properties
     */
    public function create(string $table, array $properties): string
    {
        $columns = array_map($this->column(...), $properties);
        $lines = implode(",\n    ", ['id ' . (self::IDS[$this->driver] ?? self::IDS['sqlite']), ...$columns]);

        return "CREATE TABLE {$this->quoted($table)} (\n    {$lines}\n);\n";
    }

    private function column(Property $property): string
    {
        return sprintf(
            '%s %s%s',
            $this->quoted($property->name),
            $this->type($property->schema),
            $property->isNullable() ? '' : ' NOT NULL',
        );
    }

    private function quoted(string $name): string
    {
        return $this->driver === 'mysql' ? "`{$name}`" : "\"{$name}\"";
    }

    private function type(PropertySchema $schema): string
    {
        $types = ['DateTimeImmutable' => self::TIMES[$this->driver] ?? self::TIMES['sqlite']] + self::TYPES;

        return $types[$schema->format] ?? $types[$schema->type] ?? self::text($schema);
    }

    private static function text(PropertySchema $schema): string
    {
        $longest = $schema->values === [] ? $schema->bound('max') ?? PHP_INT_MAX : self::INDEXED;

        return $longest <= self::INDEXED ? sprintf('VARCHAR(%d)', max(1, $longest)) : 'TEXT';
    }
}
