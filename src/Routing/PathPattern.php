<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;

/**
 * A compiled route path such as `/users/{id}`, with the API version it belongs to (null for none). A parameter
 * named `id` or ending in `_id` is an integer; any other is a string unless it names its type: `{slug:slug}`,
 * `{key:uuid}`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PathPattern
{
    private const array TYPES = [
        'int' => '[0-9]+',
        'string' => '[^/]+',
        'slug' => '[a-z0-9]+(?:-[a-z0-9]+)*',
        'uuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}',
    ];

    public bool $isStatic;

    public string $regex;

    /** @var array<string, string> parameter name => type */
    public array $parameters;

    public function __construct(public string $path, public ?int $version = null)
    {
        $parameters = [];
        $regex = preg_replace_callback(
            '/\{([a-z_][a-z0-9_]*)(?::([a-z]+))?\}/',
            static function (array $match) use (&$parameters): string {
                $type = $match[2] ?? self::defaultType($match[1]);
                $parameters[$match[1]] = self::assertType($type);

                return '(?P<' . $match[1] . '>' . self::TYPES[$type] . ')';
            },
            $path,
        );

        $this->parameters = $parameters;
        $this->isStatic = $parameters === [];
        $this->regex = '#^' . $regex . '\z#';
    }

    /**
     * Matches a path with parameters; the router finds a static path in its table, without the pattern.
     *
     * An integer beyond `PHP_INT_MAX` does not match. Any other value is percent-decoded once; one that decodes to
     * invalid UTF-8 or a control character does not match.
     *
     * @return array<string, int|string>|null the typed parameters, or null when the path does not match
     */
    public function match(string $path): ?array
    {
        return preg_match($this->regex, $path, $matches) === 1 ? $this->values($matches) : null;
    }

    /**
     * @param array<array-key, string> $matches
     *
     * @return array<string, int|string>|null null when an integer is beyond `PHP_INT_MAX`
     */
    private function values(array $matches): ?array
    {
        $values = [];

        foreach ($this->parameters as $name => $type) {
            $values[$name] = self::typed($type, $matches[$name]);
        }

        $typed = array_filter($values, static fn(int|string|null $value): bool => $value !== null);

        return count($typed) === count($values) ? $typed : null;
    }

    /**
     * The value of a matched segment, percent-decoded once (RFC 3986): `a%20b` gives `a b`, and `a%2Fb` gives `a/b`,
     * a slash that never splits the path since the route matched it encoded.
     */
    private static function typed(string $type, string $value): int|string|null
    {
        return $type === 'int' ? self::integer($value) : self::text(rawurldecode($value));
    }

    /**
     * The decoded text, or null when it is no valid UTF-8 or holds a control character, such as `%FF` or `%00`.
     */
    private static function text(string $decoded): ?string
    {
        return preg_match('/^[^\x00-\x1f\x7f]*\z/u', $decoded) === 1 ? $decoded : null;
    }

    /**
     * The integer of the digits, or null beyond `PHP_INT_MAX`, which `(int)` would give instead.
     */
    private static function integer(string $digits): ?int
    {
        $integer = (int) $digits;

        return $integer === PHP_INT_MAX && ltrim($digits, '0') !== (string) PHP_INT_MAX ? null : $integer;
    }

    private static function defaultType(string $name): string
    {
        return $name === 'id' || str_ends_with($name, '_id') ? 'int' : 'string';
    }

    private static function assertType(string $type): string
    {
        if (!array_key_exists($type, self::TYPES)) {
            throw new InvalidArgumentException(sprintf('Unknown route parameter type "%s".', $type));
        }

        return $type;
    }
}
