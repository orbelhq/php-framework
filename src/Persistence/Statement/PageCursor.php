<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

use JsonException;
use Orbel\Persistence\Row;

/** @internal */
final readonly class PageCursor
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private function __construct(private string $order, public bool|int|string $value, public string $id) {}

    public static function at(Row $last, OrderByClause $order): self
    {
        return new self($order->name(), $last->scalar($order->column), $last->text('id'));
    }

    public static function read(string $text, OrderByClause $order): self
    {
        try {
            $parts = json_decode((string) base64_decode(strtr($text, '-_', '+/'), true), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidCursor();
        }

        if (!is_array($parts) || !array_is_list($parts) || count($parts) !== 3) {
            throw new InvalidCursor();
        }

        [$name, $value, $id] = $parts;

        if ($name !== $order->name() || !is_string($id) || !is_scalar($value) || is_float($value)) {
            throw new InvalidCursor();
        }

        // The core never writes this character, and no database takes it.
        return str_contains("{$id}{$value}", "\0") ? throw new InvalidCursor() : new self($name, $value, $id);
    }

    /** The lines after this one, for a database that finds them with the index of the column. */
    public function comparison(string $column, string $side): Statement
    {
        return Statement::of("({$column}, id) {$side} (?, ?)", [$this->value, $this->id]);
    }

    public function text(): string
    {
        $json = json_encode([$this->order, $this->value, $this->id], self::JSON);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }
}
