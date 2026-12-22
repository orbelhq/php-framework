<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * Tells the fields of the elements of a list, such as `lines.*.quantity`, from the other fields of the rules.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ListRules
{
    private const string MARK = '.*.';

    /**
     * The fields of the body itself, a list included, without those of its elements.
     *
     * @template T
     *
     * @param array<string, T> $rules
     *
     * @return array<string, T>
     */
    public static function top(array $rules): array
    {
        $isTop = static fn(int|string $field): bool => !str_contains((string) $field, self::MARK);

        return array_filter($rules, $isTop, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The fields of the elements of each list: `['lines' => ['quantity' => ...]]` for `lines.*.quantity`.
     *
     * @template T
     *
     * @param array<string, T> $rules
     *
     * @return array<string, array<string, T>>
     */
    public static function of(array $rules): array
    {
        $lists = [];

        foreach (array_diff_key($rules, self::top($rules)) as $path => $fieldRules) {
            [$list, $field] = explode(self::MARK, $path);
            $lists[$list][$field] = $fieldRules;
        }

        return $lists;
    }
}
