<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Application\ActionMethod;
use Orbel\Application\ActionSignature;
use Orbel\Validation\Reader\ObjectReader;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Reader\ValueReader;
use ReflectionParameter;

/**
 * Gives to an action what no address orders: each field goes to the parameter that has its name.
 *
 * @internal
 */
final readonly class NamedArguments
{
    /**
     * @param array<string, ValueReader> $values the parameters that hold one field, by name
     * @param array<string, mixed> $defaults of the parameters that have one, by name
     * @param ObjectReader $input what the last parameter groups
     */
    private function __construct(
        private Sender $sender,
        private array $values,
        private array $defaults,
        private ObjectReader $input,
        private bool $hasInput,
    ) {}

    public static function of(ActionMethod $method, TypeReader $types): self
    {
        $signature = ActionSignature::withoutAddress($method);
        $optional = array_filter(
            $signature->address,
            static fn(ReflectionParameter $parameter): bool => $parameter->isDefaultValueAvailable(),
        );

        return new self(
            $types->sender,
            array_map($types->value(...), $signature->address),
            array_map(static fn(ReflectionParameter $parameter): mixed => $parameter->getDefaultValue(), $optional),
            $types->input($signature->input),
            $signature->hasInput(),
        );
    }

    /**
     * @param array<mixed> $fields by name
     * @return list<mixed> what the action receives after its caller
     */
    public function read(array $fields, FieldPath $path): array
    {
        $arguments = $this->values($this->sender->fieldsOf($fields, $this->values), $path);
        $input = $this->input->readFields(array_diff_key($fields, $this->values), $path);

        return $this->hasInput ? [...$arguments, $input] : $arguments;
    }

    /**
     * @param array<mixed> $given
     * @return list<mixed>
     */
    private function values(array $given, FieldPath $path): array
    {
        $values = [];

        foreach ($this->values as $name => $reader) {
            if (isset($given[$name])) {
                $values[] = $reader->read($given[$name], $path->in($name));
            } elseif (array_key_exists($name, $this->defaults)) {
                $values[] = $this->defaults[$name];
            } else {
                $path->in($name)->refuse('required', 'is required');
            }
        }

        return $values;
    }
}
