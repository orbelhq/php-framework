<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use LogicException;

/** @internal */
final readonly class Statement
{
    private const string TEXT = '\'[^\']*+(?:\'\'[^\']*+)*+\'|"[^"]*+"|--[^\n]*+|\/\*.*?\*\/';

    /** A text, a name, a comment, or the operator that PDO writes `??`: a sign in it is not a place. */
    private const string SKIPPED = '(?:' . self::TEXT . '|\?\?)(*SKIP)(*FAIL)';

    private const string PLACE = '/' . self::SKIPPED
        . '|(?<!ARRAY)\[(?<before>[^\[\]?]*)\?(?<after>[^\[\]?]*)\]'
        . '|(?<not>\bNOT\s+(?:\(?\s*[\w.]+\s+)?IN\s*\(\s*)?\?/is';

    private const string WRONG_PART = '/' . self::SKIPPED . '|\[\s*(?:AND|OR|WHERE)\b/is';

    private const string NOT_IN = '/\bNOT\s+(?:\(?\s*[\w.]+\s+)?IN\s*\(\s*\z/i';

    /** @param list<bool|int|string|null> $values */
    private function __construct(public string $sql, public array $values) {}

    /**
     * A part between brackets is only there when its value is not null: `[AND status = ?]`. A list takes the place of
     * one `?`: `WHERE id IN (?)`.
     *
     * @param list<mixed> $values
     */
    public static function of(string $sql, array $values): self
    {
        [$left, $given] = [array_reverse($values), []];
        $expand = static function (array $part) use ($sql, &$left, &$given): string {
            $value = $left === [] ? throw self::wrongCount($sql) : array_pop($left);

            if (isset($part['after']) && $value === null) {
                return '';
            }

            $all = is_array($value) ? self::list($value) : [$value];
            array_push($given, ...array_map(ColumnValue::plain(...), $all));
            $before = ($part['before'] ?? '') . ($part['not'] ?? '');

            return $before . self::places($before, count($all)) . ($part['after'] ?? '');
        };
        $text = (string) preg_replace_callback(self::PLACE, $expand, $sql);

        if (preg_match(self::WRONG_PART, $text) === 1) {
            throw new LogicException("A part between brackets holds one ?, and no other bracket: \"{$sql}\".");
        }

        return $left === [] ? new self($text, $given) : throw self::wrongCount($sql);
    }

    /** PostgreSQL names its places `$1` and `$2`, and `??` is there its operator `?`. */
    public function withNumberedPlaces(): string
    {
        $count = 0;
        $name = static function (array $found) use (&$count): string {
            return isset($found['place']) ? '$' . ++$count : ($found['operator'] ?? $found['text'] ?? '');
        };
        $signs = '/(?<text>' . self::TEXT . ')|(?<operator>\?)\?|(?<place>\?)/s';

        return (string) preg_replace_callback($signs, $name, $this->sql, flags: PREG_UNMATCHED_AS_NULL);
    }

    /**
     * @param array<mixed> $values
     * @return list<mixed>
     */
    private static function list(array $values): array
    {
        return in_array(null, $values, true)
            ? throw new LogicException('A list of values holds null, and nothing is equal to null in SQL.')
            : array_values($values);
    }

    private static function places(string $before, int $count): string
    {
        // Nothing is outside of a list that holds NULL, so no line would be found.
        if ($count === 0 && preg_match(self::NOT_IN, $before) === 1) {
            throw new LogicException(
                'NOT IN has an empty list. Put this part between brackets, and give null instead.',
            );
        }

        return $count === 0 ? 'NULL' : implode(', ', array_fill(0, $count, '?'));
    }

    private static function wrongCount(string $sql): LogicException
    {
        return new LogicException("Give one value for each ? of \"{$sql}\".");
    }
}
