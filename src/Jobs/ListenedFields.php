<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\ActionSignature;
use Orbel\Validation\TypeReader;

/**
 * What an action takes of the event that it listens to, by the names of the fields.
 *
 * @internal
 */
final readonly class ListenedFields
{
    private const int MOST_PARAMETERS = 2;

    /**
     * @param class-string $action
     * @param class-string $event
     */
    public static function refuseUnknown(string $action, string $event): void
    {
        $method = ActionMethod::of($action, 'run');
        $given = EventFields::of($event);
        $unknown = array_diff(self::of($method), $given);

        if ($unknown !== []) {
            throw new LogicException(
                "{$method->name()} takes $" . implode(', $', $unknown) . ", that {$event} does not have. "
                . 'It has: ' . implode(', ', $given) . ' (F3).',
            );
        }
    }

    /** @return list<string> */
    private static function of(ActionMethod $method): array
    {
        $signature = ActionSignature::withoutAddress($method);
        $parameters = array_keys($signature->address);

        if (count($parameters) + (int) $signature->hasInput() > self::MOST_PARAMETERS) {
            throw new LogicException(
                "{$method->name()} takes more than two fields of the event. "
                . 'Put them all in one class whose name ends with Input (F35).',
            );
        }

        $input = $signature->hasInput() ? new TypeReader()->input($signature->input)->fields : [];

        return [...$parameters, ...array_keys($input)];
    }
}
