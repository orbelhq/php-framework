<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * A rule on a field of the params, written as an attribute. A project adds its own with a class that implements it:
 *
 * ```php
 * #[Attribute(Attribute::TARGET_PROPERTY)]
 * final readonly class CountryCode implements Rule { ... }
 * ```
 */
interface Rule
{
    /**
     * What the value must be, such as `must be a valid email address`, or null when it is so. The value already has
     * the type of its property, and is never null.
     */
    public function refusal(mixed $value): ?string;

    /**
     * The keywords of JSON Schema that say the rule, such as `['maxLength' => 80]`.
     *
     * @param string $type the JSON type of the field, such as `string` or `integer`, or `file`
     *
     * @return array<string, mixed>
     */
    public function schema(string $type): array;
}
