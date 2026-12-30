<?php

declare(strict_types=1);

namespace Orbel\Application;

use Orbel\Domain\ListOf;
use Orbel\Domain\UnknownClass;
use ReflectionClass;

/** @internal */
final class ViewFields
{
    /** @var array<class-string, array<string, class-string<View>|null>> as many as the project has views */
    private static array $known = [];

    private static bool $isStarted = false;

    /** @param list<class-string> $classes among them, the views that the requests of a project show */
    public static function readAtTheStart(array $classes): void
    {
        foreach ($classes as $class) {
            if (is_subclass_of($class, View::class)) {
                self::$known[$class] ??= self::read($class);
            }
        }

        self::$isStarted = true;
    }

    /**
     * A test of a project shows a view without starting the project.
     *
     * @param class-string<View> $view
     * @return array<string, class-string<View>|null> by field, the view that shows each entity of a list
     */
    public static function of(string $view): array
    {
        return self::$known[$view] ?? (self::$isStarted ? throw UnknownClass::named($view) : self::read($view));
    }

    /**
     * @param class-string<View> $view
     * @return array<string, class-string<View>|null>
     */
    private static function read(string $view): array
    {
        $fields = [];

        foreach (new ReflectionClass($view)->getConstructor()?->getParameters() ?? [] as $field) {
            $item = ($field->getAttributes(ListOf::class)[0] ?? null)?->newInstance()->type;
            $fields[$field->getName()] = $item !== null && is_subclass_of($item, View::class) ? $item : null;
        }

        return $fields;
    }
}
