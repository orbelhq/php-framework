<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;

/**
 * Checks the rules that a route declares, once, so that a mistake stops the start and not the first request that sends
 * the field.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class DeclaredRules
{
    /** How to write each rule that takes arguments; any other rule is its name alone. */
    private const array EXAMPLES = [
        'min' => 'min:3',
        'max' => 'max:80',
        'in' => 'in:draft,published',
        'unique' => 'unique:users',
        'exists' => 'exists:users',
    ];

    /** The form of the arguments of each of these rules. */
    private const array FORMS = [
        'min' => '/^-?\d+(\.\d+)?\z/',
        'max' => '/^-?\d+(\.\d+)?\z/',
        'in' => '/[^,]/',
        'unique' => '/^[^,]+\z/',
        'exists' => '/^[^,]+\z/',
    ];

    /**
     * The rules written one way, without the spaces around each part: `required | in:a, b` is `required|in:a,b`.
     *
     * @param array<string, string> $rules field => "required|string|max:80"
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException when a rule is unknown, its arguments are not those it takes, or a list is not
     *     one that {@see DeclaredLists} takes
     */
    public static function of(array $rules): array
    {
        $declared = [];

        foreach ($rules as $field => $fieldRules) {
            $write = static fn(Rule $rule): string => self::written($field, $rule);
            $declared[$field] = implode('|', array_map($write, Rule::parse($fieldRules)));
        }

        DeclaredLists::check($declared);

        return $declared;
    }

    private static function written(string $field, Rule $rule): string
    {
        $arguments = implode(',', $rule->arguments);
        $written = $arguments === '' ? $rule->name : $rule->name . ':' . $arguments;

        return self::takes($rule->name, $arguments) ? $written : throw self::refusal($field, $rule->name, $written);
    }

    private static function takes(string $name, string $arguments): bool
    {
        return array_key_exists($name, self::FORMS)
            ? preg_match(self::FORMS[$name], $arguments) === 1
            : $arguments === '';
    }

    private static function refusal(string $field, string $name, string $written): InvalidArgumentException
    {
        $message = 'The field "%s" has the rule "%s": write it as "%s".';

        return new InvalidArgumentException(sprintf($message, $field, $written, self::EXAMPLES[$name] ?? $name));
    }
}
