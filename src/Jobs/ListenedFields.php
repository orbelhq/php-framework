<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\ActionSignature;
use Orbel\Validation\TypeReader;

/**
 * What a job gives to its action, by the names of the fields.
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
        self::refuseOthers($action, EventFields::of($event), $event);
    }

    /**
     * @param class-string $action
     * @param list<string> $given
     * @param string $giver what a sentence calls it
     */
    public static function refuseOthers(string $action, array $given, string $giver): void
    {
        $method = ActionMethod::of($action, 'run');
        $unknown = array_diff(self::of($method), $given);

        if ($unknown !== []) {
            throw new LogicException(
                "{$method->name()} takes $" . implode(', $', $unknown) . ", that {$giver} does not have. "
                . 'It has: ' . implode(', ', $given) . ' (F3).',
            );
        }
    }

    /**
     * @param class-string $action
     * @param class-string $type the only one that can hold this field
     */
    public static function refuseOtherType(string $action, string $field, string $type): void
    {
        $method = ActionMethod::of($action, 'run');
        $takesIt = in_array($field, self::of($method), true);

        if ($takesIt && ActionSignature::withoutAddress($method)->nameOf($type) !== $field) {
            throw new LogicException("{$method->name()} takes \${$field} as a {$type} (F3).");
        }
    }

    /** @return list<string> */
    private static function of(ActionMethod $method): array
    {
        $signature = ActionSignature::withoutAddress($method);
        $parameters = array_keys($signature->address);

        if (count($parameters) + (int) $signature->hasInput() > self::MOST_PARAMETERS) {
            throw new LogicException(
                "{$method->name()} takes more than two fields. "
                . 'Put them all in one class whose name ends with Input (F35).',
            );
        }

        $input = $signature->hasInput() ? new TypeReader()->input($signature->input)->fields : [];

        return [...$parameters, ...array_keys($input)];
    }
}
