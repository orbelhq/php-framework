<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use Orbel\Domain\ValueObject;
use Orbel\Http\Message\Json;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use stdClass;

/** @internal */
final readonly class ActionSignature
{
    /**
     * @param list<string> $addressNames in their order
     * @param array<string, ReflectionParameter> $address the ones that are parameters, by name
     * @param class-string $input `stdClass` when the action receives nothing else
     */
    private function __construct(public array $addressNames, public array $address, public string $input) {}

    public static function of(ActionMethod $call, string $path): self
    {
        $parameters = [];

        foreach ($call->method->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        if (self::type(array_shift($parameters)) !== Caller::class) {
            throw new LogicException("{$call->name()} begins with (Caller \$caller) (E6).");
        }

        preg_match_all('/\{(\w+)\}/', $path, $found);
        $names = $found[1];
        $address = array_intersect_key($parameters, array_flip($names));
        $input = self::input($call, array_values(array_diff_key($parameters, $address)));
        $signature = new self($names, $address, $input);

        if (!$signature->receivesTheAddress()) {
            throw self::refusal($call, $path);
        }

        return $signature;
    }

    public static function refusal(ActionMethod $call, string $path): LogicException
    {
        return new LogicException(
            "{$call->name()} receives each value of {$path} by its name, once and in the same order. When it also "
            . 'receives other fields, the first value is a parameter, and the second one a field of its input (E2).',
        );
    }

    /** @return list<string> the values of the address that are fields of the input */
    public function namesInInput(): array
    {
        return array_slice($this->addressNames, count($this->address));
    }

    /** @return list<string> all that the caller sends, except the lists and the groups of fields */
    public function namesOfOneValue(): array
    {
        $properties = new ReflectionClass($this->input)->getProperties(ReflectionProperty::IS_PUBLIC);
        $values = array_column(array_filter($properties, self::holdsOneValue(...)), 'name');

        return array_values(array_unique([...$this->addressNames, ...$values]));
    }

    private static function holdsOneValue(ReflectionProperty $property): bool
    {
        $type = self::type($property);

        return is_subclass_of($type, ValueObject::class)
            ? new ReflectionClass($type)->getConstructor()?->getNumberOfParameters() === 1
            : Json::isScalar($type);
    }

    /** With an input, only the first value is a parameter: it says which aggregate changes. */
    private function receivesTheAddress(): bool
    {
        $parameters = $this->hasInput() ? array_slice($this->addressNames, 0, 1) : $this->addressNames;

        return array_keys($this->address) === $parameters;
    }

    public function hasInput(): bool
    {
        return $this->input !== stdClass::class;
    }

    /**
     * @param list<ReflectionParameter> $rest what the address does not hold
     * @return class-string
     */
    private static function input(ActionMethod $call, array $rest): string
    {
        $type = $rest === [] ? stdClass::class : self::type($rest[0]);
        $isInput = in_array($type, [stdClass::class, PageRequest::class], true) || str_ends_with($type, 'Input');

        if (count($rest) > 1 || !$isInput || !class_exists($type)) {
            throw new LogicException(
                "{$call->name()} receives the caller, the values of its address, "
                . 'then one class whose name ends with Input (E6).',
            );
        }

        return $type;
    }

    private static function type(ReflectionParameter|ReflectionProperty|null $parameter): string
    {
        $type = $parameter?->getType();

        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }
}
