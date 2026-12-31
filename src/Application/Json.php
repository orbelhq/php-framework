<?php

declare(strict_types=1);

namespace Orbel\Application;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use stdClass;

/**
 * What an answer shows, as JSON (C12).
 *
 * @internal
 */
final class Json
{
    /** Always in UTC. */
    public const string TIME = 'Y-m-d\TH:i:s.v\Z';

    public static function write(object $shown): string
    {
        return json_encode(self::plain($shown), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** The value of one field, without the quotes of a text. */
    public static function text(mixed $value): string
    {
        $plain = self::plain($value);

        return is_string($plain) ? $plain : json_encode($plain, JSON_THROW_ON_ERROR);
    }

    /** @param string $type of a field that is always one text, one number or one boolean */
    public static function isScalar(string $type): bool
    {
        $values = [Identifier::class, Decimal::class, BackedEnum::class, DateTimeImmutable::class];

        return in_array($type, ['string', 'int', 'bool'], true)
            || array_any($values, static fn(string $value): bool => is_a($type, $value, true));
    }

    /** The same value, only made of what JSON knows. */
    public static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Identifier, $value instanceof Decimal, $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeImmutable => self::time($value),
            $value instanceof Page => ['items' => self::plain($value->items), 'nextCursor' => $value->nextCursor],
            $value instanceof ValueObject => self::valueObject($value),
            $value instanceof View, $value instanceof stdClass => self::fields($value),
            is_object($value) => throw new LogicException(
                $value::class . ' is neither a view nor a value. Give it a view that chooses each field (C12).',
            ),
            is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    private static function fields(object $shown): object
    {
        return (object) array_map(self::plain(...), get_object_vars($shown));
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::TIME);
    }

    private static function valueObject(ValueObject $value): mixed
    {
        $fields = ValueFields::of($value);

        return self::plain(count($fields) === 1 ? array_first($fields) : (object) $fields);
    }
}
