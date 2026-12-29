<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use ReflectionNamedType;
use ReflectionParameter;
use stdClass;

/** @internal */
final readonly class ActionSignature
{
    /**
     * @param array<string, ReflectionParameter> $address by name, in the order of the address
     * @param class-string $input `stdClass` when the action receives nothing else
     */
    private function __construct(public array $address, public string $input) {}

    public static function of(ActionMethod $call, string $path): self
    {
        $parameters = [];

        foreach ($call->method->getParameters() as $parameter) {
            $parameters[$parameter->getName()] = $parameter;
        }

        if (self::type(array_shift($parameters)) !== Caller::class) {
            throw new LogicException("{$call->name()} begins with (Caller \$caller) (E6).");
        }

        preg_match_all('/\{(\w+)\}/', $path, $names);
        $address = array_intersect_key($parameters, array_flip($names[1]));

        if (array_keys($address) !== $names[1]) {
            throw new LogicException(
                "{$call->name()} receives each value of {$path} by its name, in the same order (E2).",
            );
        }

        return new self($address, self::input($call, array_values(array_diff_key($parameters, $address))));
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

    private static function type(?ReflectionParameter $parameter): string
    {
        $type = $parameter?->getType();

        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }
}
