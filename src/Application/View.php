<?php

declare(strict_types=1);

namespace Orbel\Application;

use LogicException;
use Orbel\Domain\AggregateRoot;

/** What an answer shows: only the fields of its constructor, each with all that it holds. */
abstract readonly class View
{
    /** Each field takes the public field with the same name, and `$version` takes `version()`. */
    final public static function of(AggregateRoot $aggregate): static
    {
        $known = ['version' => $aggregate->version(), ...get_object_vars($aggregate)];

        return self::filled(static::class, $aggregate::class, $known);
    }

    /**
     * @template T of View
     * @param class-string<T> $view
     * @param array<mixed> $known the public fields of the source, by name
     * @return T
     */
    private static function filled(string $view, string $source, array $known): self
    {
        $shown = [];

        foreach (ViewFields::of($view) as $name => $item) {
            if (!array_key_exists($name, $known)) {
                throw new LogicException(
                    "{$view} shows \${$name}, that {$source} does not have as a public field (C12).",
                );
            }

            $shown[$name] = self::shown($item, $known[$name]);
        }

        return new $view(...$shown);
    }

    /**
     * An entity of a list is never sent: the list of the view says which view shows it.
     *
     * @param class-string<self>|null $item
     */
    private static function shown(?string $item, mixed $value): mixed
    {
        if (!is_array($value) || $item === null) {
            return $value;
        }

        return array_map(
            static fn(mixed $entity): self => is_object($entity)
                ? self::filled($item, $entity::class, get_object_vars($entity))
                : throw new LogicException("{$item} shows an entity, not a " . get_debug_type($entity) . ' (C12).'),
            $value,
        );
    }
}
