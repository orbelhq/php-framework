<?php

declare(strict_types=1);

namespace Orbel\Validation;

use LogicException;
use ReflectionParameter;
use ReflectionProperty;

/** @internal */
final readonly class Limits
{
    private const array TYPES = [
        Between::class => ['int'],
        Length::class => ['string', 'array'],
        OneOf::class => ['string'],
    ];

    private function __construct(public ?Between $between, public ?Length $length, public ?OneOf $choice) {}

    public static function of(ReflectionParameter|ReflectionProperty $field, string $name): self
    {
        $type = ltrim((string) $field->getType(), '?');

        foreach (self::TYPES as $limit => $types) {
            if (self::read($field, $limit) !== null && !in_array($type, $types, true)) {
                throw new LogicException(
                    "{$name} is of the type {$type}, that {$limit} does not check. "
                    . 'Remove it, or change the type (E6).',
                );
            }
        }

        $length = self::read($field, Length::class);
        $choice = self::read($field, OneOf::class);

        if ($length !== null && $choice !== null) {
            throw new LogicException("{$name} already says each text that it accepts. Remove its Length (E6).");
        }

        return new self(self::read($field, Between::class), $length, $choice);
    }

    /**
     * @template T of object
     * @param class-string<T> $limit
     * @return ?T
     */
    private static function read(ReflectionParameter|ReflectionProperty $field, string $limit): ?object
    {
        return ($field->getAttributes($limit)[0] ?? null)?->newInstance();
    }
}
