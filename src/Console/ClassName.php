<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;
use Orbel\Data\Plural;
use Orbel\PHPStan\VagueName;

/**
 * The name of a class that a generator writes, as `orbel check` wants it: PascalCase, with no vague word, and of at
 * most 40 characters, so that every line of the generated files holds in 120 columns.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ClassName
{
    /** The words that PHP keeps for itself, which no class can be named: `orbel make:resource List` writes no code. */
    private const array RESERVED = [
        'abstract', 'and', 'array', 'as', 'bool', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
        'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor',
        'endforeach', 'endif', 'endswitch', 'endwhile', 'eval', 'exit', 'extends', 'false', 'final', 'finally',
        'float', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include', 'instanceof',
        'insteadof', 'int', 'interface', 'isset', 'iterable', 'list', 'match', 'mixed', 'namespace', 'never', 'new',
        'null', 'object', 'or', 'parent', 'print', 'private', 'protected', 'public', 'readonly', 'require', 'return',
        'self', 'static', 'string', 'switch', 'this', 'throw', 'trait', 'true', 'try', 'unset', 'use', 'var', 'void',
        'while', 'xor', 'yield',
    ];

    /** The classes that the generated files import, which a generated class cannot be named: `make:resource Page`. */
    private const array IMPORTED = [
        'arguments', 'command', 'input', 'middlewareinterface', 'model', 'output', 'override', 'page', 'paginated',
        'repository', 'requesthandlerinterface', 'resource', 'responseinterface', 'router', 'serverrequestinterface',
        'testcase',
    ];

    /**
     * @param string $hint what to give instead, such as `orbel make:middleware RequireAdmin`
     *
     * @throws InvalidArgumentException when the name is not PascalCase, is too long, is a word of PHP or a class that
     *     the generated code uses, itself or in its plural, or holds a vague word
     */
    public static function of(string $name, string $hint): string
    {
        $names = array_map(strtolower(...), [$name, Plural::of($name)]);
        $taken = array_intersect($names, [...self::RESERVED, ...self::IMPORTED]) !== [];

        return match (true) {
            preg_match('/^[A-Z][A-Za-z0-9]{0,39}\z/', $name) !== 1 => throw new InvalidArgumentException(
                'Give a name in PascalCase, of at most 40 characters: ' . $hint,
            ),
            $taken => throw new InvalidArgumentException(
                sprintf('%s is a word of PHP or a class that the generated code uses: %s', $name, $hint),
            ),
            default => self::precise($name, $hint),
        };
    }

    /**
     * @throws InvalidArgumentException when the name, or the plural that names its module or its variable, holds a
     *     vague word, such as `data` in `UserData`
     */
    private static function precise(string $name, string $hint): string
    {
        $names = [$name, Plural::of($name), Plural::of(lcfirst($name))];
        $hasWords = static fn(array $words): bool => $words !== [];
        $vague = array_find(array_map(VagueName::in(...), $names), $hasWords) ?? [];
        $message = 'The name %s is vague (%s): name what it holds or does: %s';

        return $vague === []
            ? $name
            : throw new InvalidArgumentException(sprintf($message, $name, implode(', ', $vague), $hint));
    }
}
