<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;
use Orbel\Validation\Types\FileType;
use Orbel\Validation\Types\ListType;
use Orbel\Validation\Types\TypeNames;
use Orbel\Validation\Types\ValueType;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * A field of the params, read once from its property: its type, its rules, and whether it may be left out.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Field
{
    public string $name;

    public bool $isRequired;

    private bool $acceptsNull;

    /** Whether the property has a default value, that a field left out takes. */
    public bool $hasDefault;

    private bool $isLowercase;

    private ValueType $type;

    /** @var list<Rule> */
    private array $rules;

    /**
     * @throws InvalidArgumentException when no input can have the type of the property
     */
    public function __construct(private ReflectionProperty $property, bool $isPartial)
    {
        $this->name = $property->getName();
        $this->hasDefault = !$isPartial && $property->hasDefaultValue();
        $this->isRequired = !$isPartial && !$this->hasDefault;
        $this->acceptsNull = $property->getType()?->allowsNull() ?? true;
        $this->isLowercase = $property->getAttributes(Lowercase::class) !== [];
        $this->type = self::typeOf($property);
        $this->rules = array_map(
            static fn(ReflectionAttribute $rule): Rule => $rule->newInstance(),
            $property->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF),
        );
    }

    /**
     * The value sent, once its type and its rules accept it.
     */
    public function read(mixed $value, Place $place): mixed
    {
        if ($value === null && !$this->acceptsNull) {
            return $place->refuse('must not be null');
        }

        return $value === null ? null : $this->readTyped($value, $place);
    }

    private function readTyped(mixed $value, Place $place): mixed
    {
        $typed = $this->type->read($value, $place);
        $read = $this->isLowercase && is_string($typed) ? mb_strtolower($typed) : $typed;

        foreach ($read === null ? [] : $this->rules as $rule) {
            $place->check($rule->refusal($read));
        }

        return $read;
    }

    /**
     * Whether the field is an uploaded file, which only a form can hold.
     */
    public function isFile(): bool
    {
        return $this->type instanceof FileType;
    }

    public function isList(): bool
    {
        return $this->type instanceof ListType;
    }

    /**
     * Whether the text of a query can write the field: it has no object nor file.
     */
    public function isQueryable(): bool
    {
        $schema = $this->type->schema();
        $element = $schema['items'] ?? $schema;

        return is_array($element) && $element['type'] !== 'object' && ($element['format'] ?? '') !== 'binary';
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $schema = $this->type->schema();
        $rules = array_map(fn(Rule $rule): array => $rule->schema($this->kind($schema['type'])), $this->rules);
        $default = $this->hasDefault ? $this->property->getDefaultValue() : null;

        $field = array_replace($schema, ...$rules) + ($default === null ? [] : ['default' => $default]);

        return $this->acceptsNull ? self::orNull($field) : $field;
    }

    /**
     * What a rule bounds: the JSON type of the field, or `file`.
     */
    private function kind(mixed $type): string
    {
        return $this->isFile() || !is_string($type) ? 'file' : $type;
    }

    /**
     * The schema of a field that also takes null.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    public static function orNull(array $schema): array
    {
        $enum = is_array($schema['enum'] ?? null) ? ['enum' => [...$schema['enum'], null]] : [];

        return ['type' => [$schema['type'], 'null'], ...$enum] + $schema;
    }

    private static function typeOf(ReflectionProperty $property): ValueType
    {
        $type = $property->getType();
        $element = ($property->getAttributes(ListOf::class)[0] ?? null)?->newInstance();

        return match (true) {
            $element !== null => new ListType(TypeNames::typeOf($element->type)),
            $type instanceof ReflectionNamedType => TypeNames::typeOf($type->getName()),
            default => TypeNames::typeOf((string) $type),
        };
    }
}
