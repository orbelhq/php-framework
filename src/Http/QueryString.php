<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The query string of a request. A name may be repeated, `?tags=a&tags=b`: a list takes all its values, and any other
 * field the last one. PHP itself only keeps several values of a name that ends with `[]`, which no other language does.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class QueryString
{
    /** @var array<array-key, non-empty-list<string>> the values of each name, in the order sent */
    private array $values;

    /**
     * An empty value is none, unlike in a body: the empty field of a filter filters nothing.
     */
    public function __construct(string $query)
    {
        $values = [];

        foreach (explode('&', $query) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + ['', ''];

            if ($value !== '') {
                $values[urldecode($name)][] = urldecode($value);
            }
        }

        $this->values = $values;
    }

    /**
     * The query string of these values, each one repeated under its name.
     *
     * @param array<array-key, list<string>> $values
     */
    public static function write(array $values): string
    {
        $pairs = [];

        foreach ($values as $name => $texts) {
            foreach ($texts as $text) {
                $pairs[] = rawurlencode((string) $name) . '=' . rawurlencode($text);
            }
        }

        return implode('&', $pairs);
    }

    /**
     * @return non-empty-list<string>|null null when the client sent none
     */
    public function all(string $name): ?array
    {
        return $this->values[$name] ?? null;
    }

    /**
     * Whether the client sent the name as PHP writes a list, `page[]=1`: a field of one value never reads it.
     */
    public function hasBrackets(string $name): bool
    {
        $isBracketed = static fn(int|string $sent): bool => str_starts_with((string) $sent, $name . '[');

        return array_any(array_keys($this->values), $isBracketed);
    }

    public function last(string $name): ?string
    {
        $values = $this->values[$name] ?? [];

        return $values === [] ? null : $values[count($values) - 1];
    }
}
