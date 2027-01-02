<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

/**
 * The body of a trigger or of a function holds statements too, between `BEGIN` and `END`.
 *
 * @internal
 */
final class SqlBlocks
{
    private const string PROGRAM = '/\A\s*(?:CREATE|ALTER)\s(?!(?:\w+\s+){0,2}(?:TABLE|VIEW)\b)'
        . '[^;]*?\b(?:TRIGGER|FUNCTION|PROCEDURE|EVENT)\b/i';

    /** They can hold a parameter or a column named `begin`. */
    private const string PARENTHESES = '/\((?:[^()]++|(?R))*+\)/';

    /** The word can also name a column, and a block can be empty. */
    private const string FIRST = '/(?<![.\w])BEGIN\s+(?!(?:END|AND|OR|IS|IN|NOT|LIKE|BETWEEN|AS|FROM|ON)\b)\w/i';

    private const string NEXT = '/(?:\A\s*|\b(?:THEN|ELSE|DO)\s+|:\s*|\bHANDLER\s+FOR\b.*?)\K'
        . 'BEGIN\b(?!\s+(?:END|ELSE)\b)/is';

    private const string END = '/\A\s*END\b(?!\s+(?:IF|CASE|LOOP|WHILE)\b)/i';

    private int $open = 0;

    public function areOpen(): bool
    {
        return $this->open > 0;
    }

    /** @param string $sql without its texts nor its comments */
    public function read(string $sql): void
    {
        array_map($this->readStatement(...), explode(';', $sql));
    }

    private function readStatement(string $statement): void
    {
        $body = $this->open > 0 ? $statement : $this->enter($statement);

        if ($this->open > 0) {
            $this->open += (int) preg_match_all(self::NEXT, $body) - (int) preg_match(self::END, $body);
        }
    }

    /** @return string what follows the first `BEGIN` */
    private function enter(string $statement): string
    {
        if (preg_match(self::PROGRAM, $statement) !== 1) {
            return '';
        }

        $parts = preg_split(self::FIRST, (string) preg_replace(self::PARENTHESES, ' ', $statement), 2);
        $this->open = count((array) $parts) - 1;

        return $parts[1] ?? '';
    }
}
