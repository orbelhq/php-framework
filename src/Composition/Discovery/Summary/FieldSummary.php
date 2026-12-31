<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery\Summary;

use Orbel\Domain\ListOf;
use ReflectionProperty;

/**
 * One field of an event, that a published project only adds (V7).
 *
 * @internal
 */
final readonly class FieldSummary
{
    private function __construct(public string $name, public string $type, public bool $isNullable) {}

    /** @param class-string $event */
    public static function of(string $event, string $name): self
    {
        $field = new ReflectionProperty($event, $name);
        $type = $field->getType();
        $written = self::listOf($field) ?? ltrim((string) ($type ?? 'mixed'), '?');

        return new self($name, $written, $type?->allowsNull() ?? true);
    }

    /** @return ?string null when the field is not a list, or does not say of what */
    private static function listOf(ReflectionProperty $field): ?string
    {
        $item = ($field->getAttributes(ListOf::class)[0] ?? null)?->newInstance()->type;

        return $item === null ? null : "list<{$item}>";
    }
}
