<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use RuntimeException;

/**
 * The SQL of a migration. What is between quotes or in a comment is not a type, and ends no statement.
 *
 * @internal
 */
final readonly class MigrationText
{
    /** Only in capital letters: `text` is also a good name for a column. */
    public const string LONG_TEXT = '\bTEXT(?=[\s,;)]|$)';

    public const string TIME = '(?i:\bTIMESTAMPTZ\b)';

    private const string SHORT_TEXT = '(?i:\bVARCHAR\(\d+\)(?=[\s,;)]|$))';

    /** A type after `AS` or `::`, and the ones before the body of a function. */
    private const string NOT_A_COLUMN = '(?i:(?:\bAS\s+|::\s*)(?:VARCHAR|TEXT)\b'
        . '|\bCREATE\s+(?:OR\s+REPLACE\s+)?(?:FUNCTION|PROCEDURE)\b[^$\';]*+)(*SKIP)(*FAIL)';

    private const string QUOTED = '\'[^\']*+(?:\'\'[^\']*+)*+\'|"[^"]*+"|(?<tag>\$\w*+\$).*?\k<tag>'
        . '|\/\*[^*]*+(?:\*(?!\/)[^*]*+)*+\*\/';

    private const string LINE_COMMENT = '--[^\n]*+';

    private const string SKIPPED = '(?:' . self::QUOTED . '|' . self::LINE_COMMENT . ')(*SKIP)(*FAIL)';

    public function __construct(public string $sql) {}

    /** MySQL refuses a statement that is only a comment. */
    public function withoutLineComments(): self
    {
        return $this->replaced('(?:' . self::QUOTED . ')(*SKIP)(*FAIL)|' . self::LINE_COMMENT, '');
    }

    /** @param string $type the pattern of a type, such as `LONG_TEXT` */
    public function withType(string $type, string $replacement): self
    {
        return $this->replaced("{$type}|" . self::SKIPPED, $replacement);
    }

    public function sortedByBytes(): self
    {
        $column = '(?:' . self::SHORT_TEXT . '|' . self::LONG_TEXT . ')(?i:(?!\s+COLLATE\b))';

        return $this->replaced(self::NOT_A_COLUMN . "|{$column}|" . self::SKIPPED, '$0 COLLATE "C"');
    }

    /** @return list<string> */
    public function statements(): array
    {
        $parts = preg_split('/' . self::SKIPPED . '|;[ \t]*(?:\r?\n|\z)/s', $this->sql);
        $statements = array_map(trim(...), $parts === false ? throw self::tooLong() : $parts);

        return array_values(array_filter($statements, static fn(string $one): bool => $one !== ''));
    }

    private function replaced(string $pattern, string $replacement): self
    {
        return new self(preg_replace("/{$pattern}/s", $replacement, $this->sql) ?? throw self::tooLong());
    }

    private static function tooLong(): RuntimeException
    {
        return new RuntimeException('A text of this migration is too long for PHP. Write it in several statements.');
    }
}
