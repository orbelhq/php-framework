<?php

declare(strict_types=1);

namespace Orbel\Jobs\Events;

use JsonException;
use Orbel\Application\ActionMethod;
use Orbel\Validation\Fault;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\NamedArguments;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Sender;
use stdClass;

/**
 * Gives the fields of an event to an action, in the types of its own domain (F35).
 *
 * @internal
 */
final readonly class EventReader
{
    private function __construct(private NamedArguments $fields) {}

    public static function of(ActionMethod $method): self
    {
        return new self(NamedArguments::of($method, new TypeReader(sender: Sender::Event)));
    }

    /** @return list<mixed> what the action receives after its caller */
    public function read(string $payload): array
    {
        $faults = new Faults();
        $arguments = $this->fields->read(get_object_vars(self::decoded($payload)), new FieldPath($faults));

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

    /** Without the messages of the values, that can repeat what the event says about a person. */
    private static function refusal(Faults $faults): UnreadableEvent
    {
        $wrong = array_map(static fn(Fault $fault): string => "{$fault->field} {$fault->code}", $faults->all);

        return new UnreadableEvent('The action cannot read this event: ' . implode(', ', $wrong) . '.');
    }
}
