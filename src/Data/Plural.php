<?php

declare(strict_types=1);

namespace Orbel\Data;

/**
 * The English plural that names a table, a folder and a route after a model, and back: `User` is `users`,
 * `Category` is `categories`, `Address` is `addresses`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Plural
{
    /** Where a new word starts in a model name: `OrderLine` is `Order Line`, `APIKey` is `API Key`. */
    private const string WORD = '/(?<=[a-z0-9])[A-Z]|(?<=[A-Z])[A-Z](?=[a-z])/';

    public static function of(string $word): string
    {
        return match (true) {
            preg_match('/[^aeiou]y\z/i', $word) === 1 => substr($word, 0, -1) . 'ies',
            preg_match('/(s|x|z|ch|sh)\z/i', $word) === 1 => $word . 'es',
            default => $word . 's',
        };
    }

    /**
     * The table of a model: its plural in snake_case, `OrderLine` is `order_lines`, `APIKey` is `api_keys`.
     */
    public static function table(string $model): string
    {
        return self::words(self::of($model), '_');
    }

    /**
     * The route of a model: its plural in kebab-case, `OrderLine` is `order-lines`.
     */
    public static function route(string $model): string
    {
        return self::words(self::of($model), '-');
    }

    /**
     * The words of a name in PascalCase, in lowercase and joined by the separator: `APIKey` is `api key` with a space.
     */
    public static function words(string $name, string $separator): string
    {
        return strtolower((string) preg_replace(self::WORD, $separator . '$0', $name));
    }

    /**
     * The word that `of()` turns into this plural: `categories` is `category`, `boxes` is `box`, `statuses` is
     * `status`. `-es` goes only when `of()` would add it back.
     */
    public static function singular(string $plural): string
    {
        return preg_match('/[^aeiou]ies\z/i', $plural) === 1 ? substr($plural, 0, -3) . 'y' : self::withoutS($plural);
    }

    private static function withoutS(string $plural): string
    {
        return match (true) {
            self::takesEs($plural) => substr($plural, 0, -2),
            str_ends_with($plural, 's') => substr($plural, 0, -1),
            default => $plural,
        };
    }

    /**
     * Whether `of()` adds `-es` to the word left without it: `boxes` is `box`, `statuses` is `status`.
     */
    private static function takesEs(string $plural): bool
    {
        return str_ends_with($plural, 'es') && self::of(substr($plural, 0, -2)) === $plural;
    }
}
