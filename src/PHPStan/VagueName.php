<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * The vague words of a name (AGENTS.md), such as `data` or `manager`: a name made of them says nothing of its role.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class VagueName
{
    private const array WORDS = [
        'data', 'datas', 'item', 'items', 'temp', 'tmp', 'helper', 'helpers', 'manager', 'managers', 'util', 'utils',
        'misc', 'stuff', 'thing', 'things', 'foo', 'bar', 'baz',
    ];

    /**
     * The vague words of a name in camelCase, PascalCase or snake_case, such as `data` in `UserData`.
     *
     * @return list<string>
     */
    public static function in(string $name): array
    {
        $words = preg_split('/_|(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|(?<=\D)(?=\d)|(?<=\d)(?=\D)/', $name);

        return array_values(array_intersect(array_map(strtolower(...), $words === false ? [] : $words), self::WORDS));
    }
}
