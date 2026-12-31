<?php

declare(strict_types=1);

namespace Orbel\Validation\Reader;

use Orbel\Decimal\InvalidDecimal;
use Orbel\Domain\Error\Invalid;
use Orbel\Domain\ValueObject;
use Orbel\Validation\ErrorCode;
use Orbel\Validation\Fault;
use Orbel\Validation\Field;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use Orbel\Validation\Sender;
use Override;
use ReflectionClass;
use ReflectionProperty;

/** @internal */
final readonly class ObjectReader implements ValueReader
{
    /** @var array<string, ReflectionProperty>|null by name, for a class without a constructor */
    private ?array $properties;

    /**
     * @param ReflectionClass<object> $class
     * @param array<string, Field> $fields by the name that the caller writes
     * @param array<string, self> $parts by property: their fields are beside the others, such as `limit` and `cursor`
     */
    public function __construct(
        private ReflectionClass $class,
        public array $fields,
        private array $parts = [],
        private Sender $sender = Sender::Caller,
    ) {
        $hasConstructor = $class->getConstructor() !== null;
        $this->properties = $hasConstructor ? null : array_column($class->getProperties(), null, 'name');
    }

    #[Override]
    public function read(mixed $sent, FieldPath $path): ?object
    {
        $fields = $this->sender->objectIn($sent);

        if ($fields === null) {
            $path->refuse('wrong_type', 'must be an object');

            return null;
        }

        return $this->readFields($fields, $path);
    }

    /** @param array<mixed> $sent by name */
    public function readFields(array $sent, FieldPath $path): ?object
    {
        $given = $this->sender->fieldsOf($sent, $this->fields);
        $values = $this->values($given, $path);

        $ofTheParts = array_column($this->parts, 'fields');

        foreach (array_keys(array_diff_key($given, $this->fields, ...$ofTheParts)) as $unknown) {
            $path->in($unknown)->refuse(Fault::UNKNOWN_FIELD, 'is not known');
        }

        return $path->isRefused() ? null : $this->build($values, $path);
    }

    /**
     * @param array<mixed> $given
     * @return array<string, mixed>
     */
    private function values(array $given, FieldPath $path): array
    {
        $values = [];

        foreach ($this->fields as $name => $field) {
            if (array_key_exists($name, $given)) {
                $values[$field->property] = $field->value->read($given[$name], $path->in($name));
            } elseif ($field->isRequired) {
                $path->in($name)->refuse('required', 'is required');
            } elseif ($field->whenMissing !== null) {
                $values[$field->property] = $field->whenMissing;
            }
        }

        foreach ($this->parts as $property => $part) {
            $values[$property] = $part->read((object) array_intersect_key($given, $part->fields), $path);
        }

        return $values;
    }

    /** @param array<string, mixed> $values */
    private function build(array $values, FieldPath $path): ?object
    {
        try {
            return $this->properties === null
                ? $this->class->newInstanceArgs($values)
                : $this->filled($this->properties, $values);
        } catch (Invalid|InvalidDecimal $refusal) {
            $path->refuse(ErrorCode::of($refusal), $refusal->getMessage());

            return null;
        }
    }

    /**
     * @param array<string, ReflectionProperty> $properties
     * @param array<string, mixed> $values
     */
    private function filled(array $properties, array $values): object
    {
        $object = $this->class->newInstance();

        foreach ($properties as $name => $property) {
            if (array_key_exists($name, $values)) {
                $property->setValue($object, $values[$name]);
            }
        }

        return $object;
    }

    #[Override]
    public function schema(NamedSchemas $named): Schema
    {
        // The fields of a value of the business depend on nothing else: they are written where it is.
        return $this->class->isSubclassOf(ValueObject::class)
            ? $this->fieldsSchema($named)
            : $named->of($this->class->getName(), fn(): Schema => $this->fieldsSchema($named));
    }

    private function fieldsSchema(NamedSchemas $named): Schema
    {
        $fields = $this->allFields();

        return new Schema([
            'type' => 'object',
            'properties' => (object) array_map(static fn(Field $field): Schema => $field->schema($named), $fields),
            'required' => array_keys(array_filter($fields, static fn(Field $field): bool => $field->isRequired)),
            'additionalProperties' => false,
        ]);
    }

    /** @param list<string> $names the fields that the caller writes somewhere else */
    public function without(array $names): self
    {
        return clone($this, ['fields' => array_diff_key($this->fields, array_flip($names))]);
    }

    /** @return array<string, Field> with the ones of its parts, by the name that the caller writes */
    public function allFields(): array
    {
        return array_merge($this->fields, ...array_values(array_column($this->parts, 'fields')));
    }
}
