<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use BackedEnum;
use DateTimeImmutable;
use Orbel\Decimal\Decimal;
use Orbel\Domain\FileId;
use Orbel\Domain\Identifier;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\ColumnValue;
use Override;

/** @internal */
final readonly class ColumnMapping implements FieldMapping
{
    private const array SIMPLE = ['string', 'int', 'bool', DateTimeImmutable::class, Decimal::class];

    /** @param string $type a type that `accepts()` */
    public function __construct(
        private string $column,
        private string $type,
        private bool $isOptional,
    ) {}

    public static function accepts(string $type): bool
    {
        return in_array($type, self::SIMPLE, true)
            || is_subclass_of($type, Identifier::class)
            || is_subclass_of($type, BackedEnum::class);
    }

    #[Override]
    public function columns(): array
    {
        return [$this->column];
    }

    #[Override]
    public function isOptional(string $column): bool
    {
        return $this->isOptional && $column === $this->column;
    }

    #[Override]
    public function isIdentifier(): bool
    {
        return is_subclass_of($this->type, Identifier::class);
    }

    #[Override]
    public function write(mixed $value): array
    {
        return [$this->column => ColumnValue::plain($value)];
    }

    #[Override]
    public function files(mixed $value): array
    {
        return $value instanceof FileId ? [$value->value] : [];
    }

    #[Override]
    public function read(Row $row): mixed
    {
        if ($this->isOptional && $row->isEmpty($this->column)) {
            return null;
        }

        return match ($this->type) {
            'string' => $row->text($this->column),
            'int' => $row->integer($this->column),
            'bool' => $row->boolean($this->column),
            DateTimeImmutable::class => $row->time($this->column),
            Decimal::class => $row->decimal($this->column),
            default => $this->object($row),
        };
    }

    private function object(Row $row): object
    {
        $type = $this->type;

        return match (true) {
            is_subclass_of($type, BackedEnum::class) => $type::from($row->textOrInteger($this->column)),
            default => new $type($row->text($this->column)),
        };
    }
}
