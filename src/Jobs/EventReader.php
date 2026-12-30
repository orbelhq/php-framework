<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use JsonException;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\ActionSignature;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\ObjectReader;
use Orbel\Validation\TypeReader;
use Orbel\Validation\ValueReader;
use ReflectionParameter;
use stdClass;

/**
 * Gives the fields of an event to an action, in the types of its own domain (F35).
 *
 * @internal
 */
final readonly class EventReader
{
    /**
     * @param array<string, ValueReader> $values the parameters that hold one field, by name
     * @param array<string, mixed> $defaults of the parameters that have one, by name
     * @param ?ObjectReader $input the last parameter, when it groups the fields
     */
    private function __construct(private array $values, private array $defaults, private ?ObjectReader $input) {}

    public static function of(ActionMethod $method): self
    {
        $signature = ActionSignature::withoutAddress($method);
        $types = TypeReader::ofAnEvent();
        $optional = array_filter(
            $signature->address,
            static fn(ReflectionParameter $parameter): bool => $parameter->isDefaultValueAvailable(),
        );

        return new self(
            array_map($types->value(...), $signature->address),
            array_map(static fn(ReflectionParameter $parameter): mixed => $parameter->getDefaultValue(), $optional),
            $signature->hasInput() ? $types->input($signature->input) : null,
        );
    }

    /** @return list<mixed> what the action receives after its caller */
    public function read(string $payload): array
    {
        $faults = new Faults();
        $path = new FieldPath($faults);
        $event = self::decoded($payload);
        $arguments = $this->values($event, $path);

        if ($this->input !== null) {
            $arguments[] = $this->input->read($event, $path);
        }

        return $faults->all === [] ? $arguments : throw self::refusal($faults);
    }

    private static function decoded(string $payload): stdClass
    {
        try {
            $event = json_decode($payload, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new UnreadableEvent('The event is not JSON.', previous: $error);
        }

        return $event instanceof stdClass ? $event : throw new UnreadableEvent('The event has no fields.');
    }

    /** @return list<mixed> */
    private function values(stdClass $event, FieldPath $path): array
    {
        $given = get_object_vars($event);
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

    /** Without the messages of the values, that can repeat what the event says about a person. */
    private static function refusal(Faults $faults): UnreadableEvent
    {
        $wrong = array_map(static fn(Fault $fault): string => "{$fault->field} {$fault->code}", $faults->all);

        return new UnreadableEvent('The action cannot read this event: ' . implode(', ', $wrong) . '.');
    }
}
