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
    public const string LONG_TEXT = '\bTEXT(?=[\s,;)]|--|\/\*|$)';

    public const string TIME = '(?i:\bTIMESTAMPTZ\b)';

    /** An apostrophe that is written twice ends a text and begins the next one. */
    private const string QUOTED = '\b[Ee]\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|\'[^\']*+\'|"[^"]*+"|`[^`]*+`'
        . '|(?<tag>\$\w*+\$).*?\k<tag>';

    private const string BLOCK_COMMENT = '\/\*[^*]*+(?:\*(?!\/)[^*]*+)*+\*\/';

    private const string LINE_COMMENT = '--[^\n]*+';

    private const string COMMENT = self::BLOCK_COMMENT . '|' . self::LINE_COMMENT;

    private const string SKIPPED = '(?:' . self::QUOTED . '|' . self::COMMENT . ')(*SKIP)(*FAIL)';

    /** `ROLLBACK TO` only goes back to a savepoint, and `END IF` ends no transaction. */
    private const string TRANSACTION = '/\A\s*(?:BEGIN|START\s+TRANSACTION|COMMIT|ABORT'
        . '|END(?!\s+(?:IF|CASE|LOOP|WHILE)\b)|ROLLBACK(?!\s+(?:(?:WORK|TRANSACTION)\s+)?TO\b))\b/i';

    public function __construct(public string $sql) {}

    /** @return string the word that begins or ends a transaction, or nothing */
    public function transaction(): string
    {
        $blocks = new SqlBlocks();

        foreach (explode(';', $this->withoutTexts()) as $statement) {
            if (!$blocks->areOpen() && preg_match(self::TRANSACTION, $statement, $found) === 1) {
                return trim($found[0]);
            }

            $blocks->read($statement);
        }

        return '';
    }

    /** @return string its beginning, for the logs: after it, a value could be the email of a person */
    public function beforeItsValues(): string
    {
        $comments = '(?:\s|--[^\n]*+|#[^\n]*+|\/\*(?:[^*\/]|\*(?!\/)|\/(?!\*))*+\*\/)*+';
        $value = '[\'"#$]|--|\/\*|(?<!\w)\d';
        $found = preg_match("/\A{$comments}(.*?)(?:{$value}|\z)/s", $this->sql, $parts) === 1 ? $parts : ['', ''];

        return $found[0] === $this->sql ? $found[1] : "{$found[1]}…";
    }

    private function withoutComments(): self
    {
        return $this->replaced('(?:' . self::QUOTED . ')(*SKIP)(*FAIL)|' . self::COMMENT, ' ');
    }

    private function withoutTexts(): string
    {
        return $this->replaced(self::QUOTED . '|' . self::COMMENT, ' ')->sql;
    }

    /** MySQL refuses a statement that is only a comment. */
    public function withoutLineComments(): self
    {
        $kept = '(?:' . self::QUOTED . '|' . self::BLOCK_COMMENT . ')(*SKIP)(*FAIL)';

        return $this->replaced("{$kept}|" . self::LINE_COMMENT, '');
    }

    /** @param string $type the pattern of a type, such as `LONG_TEXT` */
    public function withType(string $type, string $replacement): self
    {
        return $this->replaced("{$type}|" . self::SKIPPED, $replacement);
    }

    public function sortedByBytes(): self
    {
        $statements = preg_split('/' . self::SKIPPED . '|;/s', $this->sql);
        $sorted = array_map(self::withSortedColumns(...), $statements === false ? throw self::tooLong() : $statements);

        return new self(implode(';', $sorted));
    }

    private static function withSortedColumns(string $statement): string
    {
        $bare = new self($statement)->withoutComments();
        $types = TextColumns::typesIn($bare->sql);

        return $types === '' ? $statement : $bare->withType($types, '$0 COLLATE "C"')->sql;
    }

    /** @return list<string> */
    public function statements(): array
    {
        $parts = preg_split('/' . self::SKIPPED . '|;[ \t]*(?:\r?\n|\z)/s', $this->sql);
        $blocks = new SqlBlocks();
        $statements = [];
        $wasOpen = false;

        foreach ($parts === false ? throw self::tooLong() : $parts as $part) {
            $statements[] = $wasOpen ? array_pop($statements) . ";\n{$part}" : $part;
            $blocks->read(new self($part)->withoutTexts());
            $wasOpen = $blocks->areOpen();
        }

        $trimmed = array_map(trim(...), $statements);

        return array_values(array_filter($trimmed, static fn(string $one): bool => $one !== ''));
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
