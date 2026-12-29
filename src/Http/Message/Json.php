<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Application\Page;
use Orbel\Application\View;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use Orbel\Number\Number;
use stdClass;

/** @internal */
final class Json
{
    public static function write(object $shown): string
    {
        return json_encode(self::plain($shown), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Identifier, $value instanceof Number, $value instanceof BackedEnum => $value->value,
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
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function valueObject(ValueObject $value): mixed
    {
        $fields = ValueFields::of($value);

        return self::plain(count($fields) === 1 ? array_first($fields) : (object) $fields);
    }
}
