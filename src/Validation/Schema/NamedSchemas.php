<?php

declare(strict_types=1);

namespace Orbel\Validation\Schema;

use Closure;

/**
 * The classes that a document describes once, and names everywhere else.
 *
 * @internal
 */
final class NamedSchemas
{
    /** @var array<string, Schema> by name */
    private array $known = [];

    /** @var array<class-string, bool> the ones in progress, and whether they hold themselves */
    private array $open = [];

    /**
     * @param Closure(class-string): string $name
     * @param string $place where the document keeps them, such as `#/components/schemas/`
     */
    public function __construct(private readonly Closure $name, private readonly string $place) {}

    /**
     * @param class-string $class
     * @param Closure(): Schema $describe
     */
    public function of(string $class, Closure $describe): Schema
    {
        return $this->openedReference($class) ?? $this->keep($class, $this->describedOnce($class, $describe)[0]);
    }

    /**
     * Written where it is, except when it holds itself: only a name can then say it.
     *
     * @param class-string $class
     * @param Closure(): Schema $describe
     */
    public function inPlace(string $class, Closure $describe): Schema
    {
        $reference = $this->openedReference($class);

        if ($reference !== null) {
            return $reference;
        }

        [$schema, $holdsItself] = $this->describedOnce($class, $describe);

        return $holdsItself ? $this->keep($class, $schema) : $schema;
    }

    /** @param class-string $class */
    private function openedReference(string $class): ?Schema
    {
        if (!isset($this->open[$class])) {
            return null;
        }

        $this->open[$class] = true;

        return $this->reference(($this->name)($class));
    }

    /**
     * @param class-string $class
     * @param Closure(): Schema $describe
     * @return array{Schema, bool} with whether it holds itself
     */
    private function describedOnce(string $class, Closure $describe): array
    {
        $this->open[$class] = false;
        $schema = $describe();
        $holdsItself = $this->open[$class] ?? false;
        unset($this->open[$class]);

        return [$schema, $holdsItself];
    }

    /** @param class-string $class */
    private function keep(string $class, Schema $schema): Schema
    {
        $name = ($this->name)($class);
        $this->known[$name] ??= $schema;

        // The same class can receive other fields from another address: the first one keeps the name.
        return json_encode($this->known[$name]) === json_encode($schema) ? $this->reference($name) : $schema;
    }

    private function reference(string $name): Schema
    {
        return new Schema(['$ref' => $this->place . $name]);
    }

    /** @return array<string, Schema> by name */
    public function all(): array
    {
        ksort($this->known);

        return $this->known;
    }
}
