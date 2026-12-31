<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use ReflectionMethod;
use ReflectionParameter;

/** A method as the page of the core shows it: `->split(list<int> $weights, int $places): list<self>`. */
final readonly class Signature
{
    public function __construct(private ReflectionMethod $method, private Docblock $comment) {}

    public function text(): string
    {
        $parameters = implode(', ', array_map($this->parameter(...), $this->method->getParameters()));

        if ($this->method->isConstructor()) {
            return "new {$this->method->getDeclaringClass()->getShortName()}({$parameters})";
        }

        $arrow = $this->method->isStatic() ? '::' : '->';
        $return = $this->comment->returnType() ?? FieldType::short((string) $this->method->getReturnType());

        return "{$arrow}{$this->method->name}({$parameters}): {$return}";
    }

    private function parameter(ReflectionParameter $parameter): string
    {
        $type = $this->comment->parameterType($parameter->name) ?? FieldType::short((string) $parameter->getType());
        $name = ($parameter->isVariadic() ? '...$' : '$') . $parameter->name;

        return $parameter->isDefaultValueAvailable()
            ? "{$type} {$name} = " . self::written($parameter->getDefaultValue())
            : "{$type} {$name}";
    }

    private static function written(mixed $value): string
    {
        return $value === [] ? '[]' : strtr(var_export($value, true), ['NULL' => 'null']);
    }
}
