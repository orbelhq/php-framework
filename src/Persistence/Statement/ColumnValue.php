<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use UnexpectedValueException;

/** @internal */
final class ColumnValue
{
    public static function plain(mixed $value): bool|int|string|null
    {
        return match (true) {
            is_string($value) => self::text($value),
            $value === null, is_bool($value), is_int($value) => $value,
            $value instanceof Identifier, $value instanceof BackedEnum => $value->value,
            $value instanceof Decimal => StoredDecimal::write($value),
            $value instanceof DateTimeImmutable => self::time($value),
            $value instanceof ValueObject => self::only($value),
            default => throw new LogicException(
                'The core does not store a value of the type ' . get_debug_type($value) . '. '
                . 'A number with a point is a Decimal (C25).',
            ),
        };
    }

    /** PostgreSQL would cut it there, without a word. */
    private static function text(string $text): string
    {
        return str_contains($text, "\0")
            ? throw new UnexpectedValueException('A text with the character NUL cannot be stored.')
            : $text;
    }

    /** The three databases read and sort this form, always in UTC. */
    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    private static function only(ValueObject $value): bool|int|string|null
    {
        $fields = ValueFields::of($value);

        if (count($fields) > 1) {
            throw new LogicException(
                $value::class . ' has several fields, so it is not one value of a statement. '
                . 'Give the field that you mean (C27).',
            );
        }

        return self::plain(array_first($fields));
    }
}
