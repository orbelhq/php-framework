<?php

declare(strict_types=1);

namespace Orbel\Validation\Schema;

use BackedEnum;
use Closure;
use LogicException;
use Orbel\Application\Json;
use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use Orbel\Validation\Example;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ValueReader;
use ReflectionParameter;
use ReflectionProperty;

/**
 * What the documentation says of a field beside its type: its default value, and its example.
 *
 * @internal
 */
final class FieldNotes
{
    /**
     * @param Closure(): ValueReader $reader the one of the example
     * @param string $name for the person who corrects the class
     * @return array<string, mixed> with the words of JSON Schema
     */
    public static function of(ReflectionParameter|ReflectionProperty $field, Closure $reader, string $name): array
    {
        $default = self::defaultOf($field);
        $example = ($field->getAttributes(Example::class)[0] ?? null)?->newInstance()->value;

        if ($example !== null) {
            self::refuseWrongExample($example, $reader(), $name);
        }

        return [
            ...($default === null ? [] : ['default' => $default]),
            ...($example === null ? [] : ['examples' => [$example]]),
        ];
    }

    private static function defaultOf(ReflectionParameter|ReflectionProperty $field): mixed
    {
        $hasDefault = $field instanceof ReflectionProperty
            ? $field->hasDefaultValue()
            : $field->isDefaultValueAvailable();

        $default = $hasDefault ? $field->getDefaultValue() : null;

        return self::isFixed($default) ? Json::plain($default) : null;
    }

    /** Another object can be the time of the start, or hold what nobody may read. */
    private static function isFixed(mixed $default): bool
    {
        return match (true) {
            is_array($default) => array_all($default, self::isFixed(...)),
            $default instanceof ValueObject => ValueFields::canShow($default)
                && self::isFixed(ValueFields::of($default)),
            is_object($default) => $default instanceof BackedEnum || $default instanceof Decimal,
            default => true,
        };
    }

    private static function refuseWrongExample(bool|int|string $example, ValueReader $reader, string $name): void
    {
        $faults = new Faults();
        $reader->read($example, new FieldPath($faults));

        if ($faults->all !== []) {
            throw new LogicException(
                "{$name} refuses its own #[Example]: {$faults->all[0]->message}. Write a value that it accepts (E6).",
            );
        }
    }
}
