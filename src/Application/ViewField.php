<?php

declare(strict_types=1);

namespace Orbel\Application;

use Orbel\Domain\ListOf;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * What a field of a view holds.
 *
 * @internal
 */
final readonly class ViewField
{
    /**
     * @param string $type empty for a field that has several types
     * @param string $item the type of each value of a list, empty for a field that is not one
     */
    private function __construct(public string $type, public string $item, public bool $isNullable) {}

    public static function of(ReflectionParameter $field): self
    {
        $type = $field->getType();
        $list = ($field->getAttributes(ListOf::class)[0] ?? null)?->newInstance();

        return new self(
            $type instanceof ReflectionNamedType ? $type->getName() : '',
            $list->type ?? '',
            $type?->allowsNull() === true,
        );
    }
}
