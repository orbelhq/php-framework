<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Domain\SnakeCase;

/**
 * Who wrote the fields: the core is strict with a caller, and not with a service that changes without it (B43).
 *
 * @internal
 */
enum Sender
{
    case Caller;
    case Service;

    /** Another domain of the project: a field that this one does not read is not its concern (V8). */
    case Event;

    private const int MOST_ITEMS = 1_000;

    /**
     * @param array<mixed> $sent
     * @param array<string, Field> $fields by name
     * @return array<mixed> what was sent, under the names that the fields have
     */
    public function fieldsOf(array $sent, array $fields): array
    {
        return match ($this) {
            self::Caller => $sent,
            self::Service => self::filledFieldsOf(self::knownFieldsOf($sent, array_keys($fields))),
            self::Event => self::filledFieldsOf(array_intersect_key($sent, $fields)),
        };
    }

    /** The size of its answer already limits what a service sends (B43). */
    public function listLength(): Length
    {
        return new Length(0, $this === self::Service ? PHP_INT_MAX : self::MOST_ITEMS);
    }

    public function digits(): ValueReader
    {
        return $this === self::Service ? new DigitsReader() : new TextReader();
    }

    /**
     * A field that holds nothing takes the default value of the class that receives it.
     *
     * @param array<mixed> $sent
     * @return array<mixed>
     */
    private static function filledFieldsOf(array $sent): array
    {
        return array_filter($sent, static fn(mixed $value): bool => $value !== null);
    }

    /**
     * @param array<mixed> $sent
     * @param list<string> $names
     * @return array<string, mixed>
     */
    private static function knownFieldsOf(array $sent, array $names): array
    {
        $known = [];

        foreach ($names as $name) {
            $snakeCase = SnakeCase::of($name);
            $written = array_key_exists($name, $sent) ? $name : $snakeCase;

            if (array_key_exists($written, $sent)) {
                $known[$name] = $sent[$written];
            }
        }

        return $known;
    }
}
