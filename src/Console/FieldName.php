<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\PHPStan\VagueName;

/**
 * The name of a field that a generator writes as a property of a model and an array key, never as code: a plain
 * identifier other than `id`, which every model has, with no vague word, as `orbel check` wants it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class FieldName
{
    /**
     * Why the name cannot be a field, such as `is vague (item): name what it holds`, or null when it can.
     */
    public static function problem(string $name): ?string
    {
        $vague = VagueName::in($name);

        return match (true) {
            preg_match('/^[a-z_][a-z0-9_]*\z/i', $name) !== 1, strtolower($name) === 'id'
                => 'is not a valid field name ([a-z_][a-z0-9_]*, not id)',
            $vague !== [] => sprintf('is vague (%s): name what it holds', implode(', ', $vague)),
            default => null,
        };
    }
}
