<?php

declare(strict_types=1);

namespace Orbel\Jobs\Events;

use LogicException;
use Orbel\Domain\AggregateRoot;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/** @internal */
final readonly class EventFields
{
    /**
     * @param class-string $event
     * @return list<string> what its listeners can receive
     */
    public static function of(string $event): array
    {
        $public = new ReflectionClass($event)->getProperties(ReflectionProperty::IS_PUBLIC);
        $fields = array_filter($public, static fn(ReflectionProperty $field): bool => !$field->isStatic());

        foreach ($fields as $field) {
            $type = $field->getType();

            if ($type instanceof ReflectionNamedType && is_a($type->getName(), AggregateRoot::class, true)) {
                throw new LogicException(
                    "{$event}::\${$field->getName()} is an aggregate, that changes after the event. "
                    . 'Give its identifier, and what was true at that moment (V5).',
                );
            }
        }

        return array_values(array_column($fields, 'name'));
    }
}
