<?php

declare(strict_types=1);

namespace Orbel\Application;

use LogicException;
use Orbel\Domain\AggregateRoot;
use ReflectionClass;

abstract readonly class View
{
    final public static function of(AggregateRoot $aggregate): static
    {
        $view = new ReflectionClass(static::class);
        $known = ['version' => $aggregate->version(), ...get_object_vars($aggregate)];
        $shown = [];

        foreach ($view->getConstructor()?->getParameters() ?? [] as $field) {
            $name = $field->getName();

            if (!array_key_exists($name, $known)) {
                throw new LogicException(
                    static::class . " shows \${$name}, that "
                    . $aggregate::class . ' does not have as a public field (C12).',
                );
            }

            $shown[$name] = $known[$name];
        }

        return $view->newInstanceArgs($shown);
    }
}
