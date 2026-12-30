<?php

declare(strict_types=1);

namespace Orbel\Application;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use Orbel\Decimal\Decimal;
use Orbel\Domain\Identifier;
use Orbel\Domain\ValueObject;
use stdClass;
use Throwable;

/**
 * Makes a view again from the JSON that shows it.
 *
 * @internal
 */
final class ViewReader
{
    /** @var array<class-string, ViewConstructor> as many as the project has views and values */
    private static array $constructors = [];

    /** @param list<class-string> $classes among them, the views of a project and the values that they show */
    public static function readAtTheStart(array $classes): void
    {
        foreach ($classes as $class) {
            if (is_subclass_of($class, View::class) || is_subclass_of($class, ValueObject::class)) {
                self::$constructors[$class] = ViewConstructor::of($class);
            }
        }
    }

    /**
     * @template T of View
     * @param class-string<T> $view
     * @return T
     * @throws UnreadableView when it was another view, such as before a new version of the project
     */
    public static function read(string $view, mixed $json): View
    {
        try {
            return self::object($view, $json);
        } catch (UnreadableView $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new UnreadableView("{$view} refuses its own values: {$error->getMessage()}", previous: $error);
        }
    }

    /**
     * @template T of View|ValueObject
     * @param class-string<T> $class
     * @return T
     */
    private static function object(string $class, mixed $json): View|ValueObject
    {
        $constructor = self::constructorOf($class);
        $given = $json instanceof stdClass ? get_object_vars($json) : throw new UnreadableView("This is not {$class}.");

        if (array_keys($given) !== array_keys($constructor->fields)) {
            throw new UnreadableView("{$class} shows other fields than the ones of its constructor.");
        }

        $values = [];

        foreach ($constructor->fields as $name => $field) {
            $shown = $given[$name] ?? null;
            $values[$name] = $shown === null && $field->isNullable
                ? null
                : self::field($field, $shown)
                    ?? throw new UnreadableView("{$class}::\${$name} cannot be read again.");
        }

        return $constructor->build($class, $values);
    }

    /** @param class-string $class */
    private static function constructorOf(string $class): ViewConstructor
    {
        return self::$constructors[$class] ?? throw new UnreadableView("{$class} is not a class of this project.");
    }

    /** @return mixed null when the type of the field does not hold this value */
    private static function field(ViewField $field, mixed $json): mixed
    {
        if ($field->type !== 'array') {
            return self::value($field->type, $json);
        }

        if ($field->item === '') {
            throw new UnreadableView('Write #[ListOf(…)] before each list of a view, to say what it holds.');
        }

        $value = static fn(mixed $one): mixed => self::value($field->item, $one);
        $items = is_array($json) ? array_map($value, $json) : [null];

        return in_array(null, $items, true) ? null : $items;
    }

    private static function value(string $type, mixed $json): mixed
    {
        return match (true) {
            is_subclass_of($type, ValueObject::class) => self::valueObject($type, $json),
            $json === null => null,
            is_subclass_of($type, View::class) => self::object($type, $json),
            is_subclass_of($type, BackedEnum::class) => is_int($json) || is_string($json) ? $type::from($json) : null,
            get_debug_type($json) === $type => $json,
            // JSON writes 1.0 as 1.
            $type === 'float' && is_int($json) => (float) $json,
            is_string($json) => self::ofText($type, $json),
            default => null,
        };
    }

    private static function ofText(string $type, string $text): mixed
    {
        return match (true) {
            $type === Decimal::class, is_subclass_of($type, Identifier::class) => new $type($text),
            $type === DateTimeImmutable::class => self::time($text),
            default => null,
        };
    }

    private static function time(string $text): ?DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromFormat(Json::TIME, $text, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }

    /**
     * One that has a single field is shown as this field (C27).
     *
     * @param class-string<ValueObject> $class
     */
    private static function valueObject(string $class, mixed $json): ValueObject
    {
        $fields = self::constructorOf($class)->fields;
        $object = count($fields) === 1 ? (object) [array_key_first($fields) => $json] : $json;

        return self::object($class, $object);
    }
}
