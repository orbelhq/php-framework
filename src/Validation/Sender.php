<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Domain\SnakeCase;
use Orbel\Validation\Reader\DigitsReader;
use Orbel\Validation\Reader\TextReader;
use Orbel\Validation\Reader\ValueReader;
use stdClass;

/**
 * Who wrote the fields: the core is strict with a caller, and not with a service that changes without it (B43).
 *
 * @internal
 */
enum Sender
{
    case Caller;
    case Service;
    /** A class of the project read the message, as arrays, to check who signed it. */
    case Webhook;

    /** Another domain of the project: a field that this one does not read is not its concern (V8). */
    case Event;

    private const int MOST_ITEMS = 1_000;

    /**
     * @param array<mixed> $sent
     * @param array<string, mixed> $fields the ones that are read, by name
     * @return array<mixed> what was sent, under the names that the fields have
     */
    public function fieldsOf(array $sent, array $fields): array
    {
        return match ($this) {
            self::Caller => $sent,
            self::Service, self::Webhook => self::filledFieldsOf(self::knownFieldsOf($sent, array_keys($fields))),
            self::Event => self::filledFieldsOf(array_intersect_key($sent, $fields)),
        };
    }

    /** @return array<mixed>|null what an object holds, by name, or null for another value */
    public function objectIn(mixed $sent): ?array
    {
        return match (true) {
            $sent instanceof stdClass => get_object_vars($sent),
            // In an array of PHP, an object without a field and an empty list are the same.
            $this === self::Webhook && is_array($sent) && ($sent === [] || !array_is_list($sent)) => $sent,
            default => null,
        };
    }

    /** The size of its message already limits what a service sends (B43). */
    public function listLength(): Length
    {
        return new Length(0, $this->isAService() ? PHP_INT_MAX : self::MOST_ITEMS);
    }

    public function digits(): ValueReader
    {
        return $this->isAService() ? new DigitsReader() : new TextReader();
    }

    private function isAService(): bool
    {
        return $this === self::Service || $this === self::Webhook;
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
