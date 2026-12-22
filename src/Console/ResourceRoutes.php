<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Data\Plural;
use Orbel\Validation\Rule;

/**
 * The values of the routes of a domain and of the rules of its controller, written like the skeleton's, for
 * `make:resource` and `make:api`: the routes of its actions in a file of the version, `routes/v{n}/{plural}.php`,
 * their rules as constants of the controller.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class ResourceRoutes
{
    private const int WIDTH = 120;

    /**
     * @param array<string, string> $rules field => validation rules of the creation
     * @param string $path such as `/order-lines`
     *
     * @return array<string, string> placeholder => value, for the `routes` stub and the `routes/` and `rules/` parts of
     *     `ActionStubs`
     */
    public static function values(string $name, array $rules, string $path): array
    {
        $one = Plural::words($name, ' ');
        $article = in_array($one[0], ['a', 'e', 'i', 'o'], true) ? 'an' : 'a';

        return [
            '{{path}}' => $path,
            '{{one}}' => $article . ' ' . $one,
            '{{many}}' => Plural::of($one),
            '{{index}}' => self::export('INDEX', Rule::filters($rules)),
            '{{store}}' => self::export('STORE', $rules),
            '{{update}}' => self::export('UPDATE', Rule::optional($rules)),
        ];
    }

    /**
     * The array of a rules constant, on the line of the constant when it fits in 120 characters.
     *
     * @param array<string, string> $rules
     */
    private static function export(string $constant, array $rules): string
    {
        $entries = array_map(self::entry(...), array_keys($rules), $rules);
        $line = sprintf('[%s]', implode(', ', $entries));
        $fits = strlen(sprintf('    public const array %s = %s;', $constant, $line)) <= self::WIDTH;

        return $fits ? $line : "[\n        " . implode(",\n        ", $entries) . ",\n    ]";
    }

    /**
     * `'field' => 'rules'`, the rules cut after a comma, such as a long `in:`, so that each line of the multi-line
     * array keeps within 120 characters.
     */
    private static function entry(string $field, string $rule): string
    {
        $key = var_export($field, true) . ' => ';
        // The first line is the longest: its indent, the key and the comma.
        $room = self::WIDTH - strlen(sprintf('        %s,', $key));
        $quoted = array_map(self::quoted(...), self::pieces($rule, $room));

        return $key . implode("\n            . ", $quoted);
    }

    private static function quoted(string $piece): string
    {
        return var_export($piece, true);
    }

    /**
     * @return non-empty-list<string> the rules in pieces of `$room` characters at most once quoted, cut after a
     *     comma; a piece without a comma stays whole
     */
    private static function pieces(string $rule, int $room): array
    {
        $values = explode(',', $rule);
        $pieces = [array_shift($values)];

        foreach ($values as $value) {
            $pieces = self::packed($pieces, $value, $room);
        }

        return $pieces;
    }

    /**
     * @param non-empty-list<string> $pieces the rules so far, each piece on its own line
     *
     * @return non-empty-list<string>
     */
    private static function packed(array $pieces, string $value, int $room): array
    {
        $last = array_pop($pieces);
        $joined = $last . ',' . $value;

        return strlen(self::quoted($joined)) <= $room ? [...$pieces, $joined] : [...$pieces, $last . ',', $value];
    }
}
