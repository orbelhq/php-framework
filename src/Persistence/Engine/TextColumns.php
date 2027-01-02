<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

/**
 * Finds the type of each column of text by its place, because a column can have the name of a type.
 *
 * @internal
 */
final class TextColumns
{
    private const string NAME = '(?!(?:CONSTRAINT|LIKE)\b)(?:"(?:[^"]|"")*+"|[\w$\x80-\xff]++)\s*+';

    private const string LETTERS = '(?:pg_catalog\.)?(?:"(?:text|bpchar|varchar)"|(?:TEXT|BPCHAR|VARCHAR'
        . '|(?:NATIONAL\s+|N)?CHAR(?:ACTER)?(?:\s+VARYING)?)\b)(?:\s*\(\s*\d+\s*\))?';

    private const string TYPE = '(?>' . self::LETTERS
        . '(?:\s*\[\s*\d*\s*\]|\s+ARRAY\b|\s+(?:STORAGE|COMPRESSION)\s+\w+)*)' . self::NOT_SORTED;

    /** The order can follow the other words of the column. */
    private const string NOT_SORTED = '(?!(?:[^(),\'"]|\'[^\']*+\'|"[^"]*+"|(?<group>\((?:[^()]++|(?&group))*+\)))*?'
        . '\bCOLLATE\b)';

    private const string CREATES = '/\A\s*CREATE\s+(?:(?:GLOBAL|LOCAL|TEMP|TEMPORARY|UNLOGGED|FOREIGN)\s+)*+'
        . '(?:TABLE|TYPE|DOMAIN|SCHEMA)\b/i';

    /** The names that a read gives are not columns with a type. */
    private const string CREATED = '(?i:\bAS\b[\s(]*(?:SELECT|WITH)\b.*+(*SKIP)(*FAIL)'
        . '|(?:[(,]\s*+' . self::NAME . '|\bDOMAIN\s+[^\s(]++\s+(?:AS\s+)?+)\K' . self::TYPE . ')';

    private const string ALTERS = '/\A\s*ALTER\s+(?:FOREIGN\s+)?(?:TABLE|TYPE)\b/i';

    private const string ALTERED = '(?i:(?:\bADD\b(?:\s+(?:COLUMN|ATTRIBUTE)\b)?+(?:\s+IF\s+NOT\s+EXISTS\b)?+\s*+'
        . self::NAME . '|\bTYPE\s+)\K' . self::TYPE . ')';

    /**
     * @param string $statement without its comments
     * @return string the pattern of these types, or nothing when this statement has no column
     */
    public static function typesIn(string $statement): string
    {
        return match (1) {
            preg_match(self::CREATES, $statement) => self::CREATED,
            preg_match(self::ALTERS, $statement) => self::ALTERED,
            default => '',
        };
    }
}
