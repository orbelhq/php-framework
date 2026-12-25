<?php

declare(strict_types=1);

namespace Orbel\Database;

use PDO;

/**
 * The named values of a statement for MySQL, which has none: PDO numbers them there, and then takes each name once.
 * Numbered here, a name can be written several times, and the server still prepares the statement.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class NamedValues
{
    /** A name after its colon; a text, a quoted name and a comment are skipped, and stay as they are. */
    private const string NAME = <<<'REGEX'
        ~(?:'(?:[^'\\]++|\\.|'')*+'|"(?:[^"\\]++|\\.|"")*+"|`[^`]*+`
        |/\*[^*]*+(?:\*(?!/)[^*]*+)*+\*/|(?:--(?=\s)|\#)[^\n]*+)(*SKIP)(*FAIL)
        |(?<!:):([a-zA-Z0-9_]++)~sx
        REGEX;

    /**
     * The statement and its values as the driver of the connection takes them.
     *
     * @param array<array-key, mixed> $values
     *
     * @return array{string, array<array-key, mixed>}
     */
    public static function numbered(PDO $pdo, string $sql, array $values): array
    {
        return array_is_list($values) || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== Dialect::Mysql->value
            ? [$sql, $values]
            : self::inOrder($sql, $values);
    }

    /**
     * The statement and its values, in the order that it takes them. Without a value for each name, or with one that no
     * name takes, both stay as they are, for PDO to refuse them.
     *
     * @param array<array-key, mixed> $values
     *
     * @return array{string, array<array-key, mixed>}
     */
    private static function inOrder(string $sql, array $values): array
    {
        $byName = [];

        foreach ($values as $name => $value) {
            $byName[ltrim((string) $name, ':')] = $value;
        }

        preg_match_all(self::NAME, $sql, $found);
        $names = $found[1];

        if (array_diff($names, array_keys($byName)) !== [] || array_diff(array_keys($byName), $names) !== []) {
            return [$sql, $values];
        }

        $numbered = array_map(static fn(string $name): mixed => $byName[$name], $names);

        return [(string) preg_replace(self::NAME, '?', $sql), $numbered];
    }
}
