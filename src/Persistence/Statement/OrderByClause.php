<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use LogicException;

/** @internal */
final readonly class OrderByClause
{
    /** @param string $source the text without its order */
    private function __construct(public string $source, public string $column, private bool $isUp) {}

    /** Without an order, the last created comes first: an identifier follows the time. */
    public static function in(string $sql): self
    {
        if (preg_match('/\bORDER\s+BY\b/i', $sql) !== 1) {
            return new self($sql, 'id', false);
        }

        if (preg_match('/\A(.*)\bORDER\s+BY\s+(\w+)(?:\s+(ASC|DESC))?\s*\z/is', $sql, $part) !== 1) {
            throw new LogicException(
                "\"{$sql}\": "
                . 'a page follows one column of its SELECT, such as ORDER BY due_on or ORDER BY due_on DESC (H5).',
            );
        }

        return new self($part[1], $part[2], strtoupper($part[3] ?? '') !== 'DESC');
    }

    public function sql(): string
    {
        $way = $this->isUp ? 'ASC' : 'DESC';

        return $this->column === 'id' ? "id {$way}" : "{$this->column} {$way}, id {$way}";
    }

    public function side(): string
    {
        return $this->isUp ? '>' : '<';
    }

    public function name(): string
    {
        return ($this->isUp ? '' : '-') . $this->column;
    }
}
