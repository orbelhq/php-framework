<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use BackedEnum;
use DateTimeImmutable;
use LogicException;
use Orbel\Application\View;
use Orbel\Decimal\Decimal;
use Orbel\Domain\Identifier;
use Orbel\Domain\ListOf;
use Orbel\Domain\ValueObject;
use Orbel\Validation\Schema\NamedSchemas;
use Orbel\Validation\Schema\Schema;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Describes what an answer shows, from the classes of the views.
 *
 * @internal
 */
final readonly class ViewSchemas
{
    private const array OF_PHP = [
        'string' => ['type' => 'string'],
        'bool' => ['type' => 'boolean'],
        'int' => ['type' => 'integer', 'format' => 'int64'],
        DateTimeImmutable::class => ['type' => 'string', 'format' => 'date-time'],
        Decimal::class => ['type' => 'string', 'format' => 'decimal'],
    ];

    public function __construct(private NamedSchemas $named) {}

    /** @param class-string $view */
    public function of(string $view): Schema
    {
        return $this->named->of($view, fn(): Schema => $this->fields($view));
    }

    public static function page(Schema $item): Schema
    {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'items' => ['type' => 'array', 'items' => $item],
                'nextCursor' => ['type' => ['string', 'null']],
            ],
            'required' => ['items', 'nextCursor'],
        ]);
    }

    /**
     * A new field breaks no client, so nothing says that there are no others.
     *
     * @param class-string $class
     */
    private function fields(string $class): Schema
    {
        $fields = [];

        foreach (new ReflectionClass($class)->getConstructor()?->getParameters() ?? [] as $field) {
            $fields[$field->getName()] = $this->field($field);
        }

        return new Schema([
            'type' => 'object',
            'properties' => (object) $fields,
            'required' => array_keys($fields),
        ]);
    }

    private function field(ReflectionParameter $field): Schema
    {
        $type = $field->getType();
        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
        $schema = $name === 'array' ? $this->listOf($field) : $this->ofType($name, $field);

        return $type?->allowsNull() === true ? self::orNull($schema) : $schema;
    }

    private static function orNull(Schema $schema): Schema
    {
        return new Schema(['anyOf' => [$schema, new Schema(['type' => 'null'])]]);
    }

    private function listOf(ReflectionParameter $field): Schema
    {
        $item = ($field->getAttributes(ListOf::class)[0] ?? null)?->newInstance()->type;

        return $item === null
            ? throw self::refusal($field, 'is a list. Say its class, such as #[ListOf(OrderLineView::class)]')
            : new Schema(['type' => 'array', 'items' => $this->ofType($item, $field)]);
    }

    private function ofType(string $type, ReflectionParameter $field): Schema
    {
        return match (true) {
            array_key_exists($type, self::OF_PHP) => new Schema(self::OF_PHP[$type]),
            is_subclass_of($type, Identifier::class) => new Schema(['type' => 'string', 'format' => 'uuid']),
            is_subclass_of($type, BackedEnum::class) => self::choice($type::cases()),
            is_subclass_of($type, ValueObject::class) => $this->valueObject($type),
            is_subclass_of($type, View::class) => $this->of($type),
            default => throw self::refusal(
                $field,
                'has a type that nobody can describe. Show a text, an int, a bool, a time, a value or a view',
            ),
        };
    }

    /** @param list<BackedEnum> $cases */
    private static function choice(array $cases): Schema
    {
        $values = array_column($cases, 'value');

        return new Schema(['type' => is_int(array_first($values)) ? 'integer' : 'string', 'enum' => $values]);
    }

    /** @param class-string<ValueObject> $class */
    private function valueObject(string $class): Schema
    {
        $fields = new ReflectionClass($class)->getConstructor()?->getParameters() ?? [];

        return $this->named->inPlace(
            $class,
            fn(): Schema => count($fields) === 1 ? $this->field($fields[0]) : $this->fields($class),
        );
    }

    private static function refusal(ReflectionParameter $field, string $correction): LogicException
    {
        return new LogicException(
            "{$field->getDeclaringClass()?->getName()}::\${$field->getName()} {$correction} (E9).",
        );
    }
}
