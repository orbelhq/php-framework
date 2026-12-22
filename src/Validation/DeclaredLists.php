<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;

/**
 * Checks the lists that a route declares, once, at the start: `'lines' => 'required|array|max:50'` with a field of its
 * elements, `'lines.*.quantity' => 'required|integer'`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class DeclaredLists
{
    /** One level: a list, then a field of its elements. */
    private const string FIELD = '/^([^.*]+)\.\*\.[^.*]+\z/';

    /** What the rules of a list hold: `max` bounds the work and the errors of one request. */
    private const array LIST_RULES = ['array', 'max'];

    /** The rules that no field of an element has: a column holds a list whole, and a form gives it no types. */
    private const array REFUSED = ['unique', 'file', 'image'];

    /**
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @throws InvalidArgumentException when a field of a list, or its list, is not written as above
     */
    public static function check(array $rules): void
    {
        $problem = static fn(int|string $field): ?string => self::problem((string) $field, $rules);
        $problems = [...array_map($problem, array_keys($rules)), self::fileProblem($rules)];
        $first = array_find($problems, static fn(?string $problem): bool => $problem !== null);

        if ($first !== null) {
            throw new InvalidArgumentException($first);
        }
    }

    /**
     * @param array<string, string> $rules
     */
    private static function problem(string $field, array $rules): ?string
    {
        return str_contains($field, '*') ? self::pathProblem($field, $rules) : null;
    }

    /**
     * @param array<string, string> $rules
     */
    private static function pathProblem(string $field, array $rules): ?string
    {
        return preg_match(self::FIELD, $field, $match) === 1
            ? self::listProblem($field, $match[1], $rules) ?? self::elementProblem($field, $rules[$field])
            : sprintf('The field "%s" is no field of a list: write it as "lines.*.quantity".', $field);
    }

    /**
     * @param array<string, string> $rules
     */
    private static function listProblem(string $field, string $list, array $rules): ?string
    {
        $message = 'The field "%s" is a field of the list "%s": declare "%s" with "array|max:50".';
        $missing = array_diff(self::LIST_RULES, self::names($rules[$list] ?? ''));

        return $missing === [] ? null : sprintf($message, $field, $list, $list);
    }

    private static function elementProblem(string $field, string $rules): ?string
    {
        $refused = array_intersect(self::names($rules), self::REFUSED);

        return $refused === []
            ? null
            : sprintf('The field "%s" of a list cannot have the rule "%s".', $field, current($refused));
    }

    /**
     * @param array<string, string> $rules
     */
    private static function fileProblem(array $rules): ?string
    {
        return ListRules::of($rules) !== [] && Rule::takeFiles($rules)
            ? 'A route that takes a file reads a form, which gives no type to the fields of a list: use two routes.'
            : null;
    }

    /**
     * @return list<string>
     */
    private static function names(string $rules): array
    {
        return array_map(static fn(Rule $rule): string => $rule->name, Rule::parse($rules));
    }
}
