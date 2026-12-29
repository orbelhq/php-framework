<?php

declare(strict_types=1);

namespace Orbel\Http;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Orbel\Action\Page;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueObject;
use Orbel\Number\Number;
use ReflectionClass;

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
            $value instanceof AggregateRoot => throw new LogicException(
                $value::class . ' is an aggregate. A view chooses each field that it shows (C12).',
            ),
            is_object($value) => (object) array_map(self::plain(...), get_object_vars($value)),
            is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function valueObject(ValueObject $value): mixed
    {
        $received = array_column(new ReflectionClass($value)->getConstructor()?->getParameters() ?? [], 'name', 'name');
        $fields = array_intersect_key(get_object_vars($value), $received);

        if (count($fields) !== count($received)) {
            throw new LogicException(
                $value::class . ' hides a field of its constructor. '
                . 'Make it public, so that the kernel can write it (C27).',
            );
        }

        return self::plain(count($fields) === 1 ? array_first($fields) : (object) $fields);
    }
}
