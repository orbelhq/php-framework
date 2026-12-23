<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;

/**
 * A part of a path between two `/`: a literal, or a parameter, `{name}` for a text, `{id:int}` for a positive integer
 * and `{key:uuid}` for a UUID.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Segment
{
    private const string PARAMETER = '/^\{([a-z_][a-z0-9_]*)(?::(int|uuid))?\}\z/i';

    /** The kind of a parameter, by the type that the path gives it. */
    private const array KINDS = ['' => 'text', 'int' => 'int', 'uuid' => 'uuid'];

    private const string LITERAL = '/^(?!\.{1,2}\z)[A-Za-z0-9._~-]+\z/';

    private const string UUID = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i';

    /**
     * @param 'literal'|'text'|'int'|'uuid' $kind
     * @param string $text the literal, or the name of the parameter
     */
    private function __construct(public string $kind, public string $text) {}

    /**
     * @throws InvalidArgumentException when the part is neither
     */
    public static function parse(string $part): self
    {
        if (preg_match(self::PARAMETER, $part, $match) === 1) {
            return new self(self::KINDS[$match[2] ?? ''], $match[1]);
        }

        return preg_match(self::LITERAL, $part) === 1
            ? new self('literal', $part)
            : throw new InvalidArgumentException(sprintf(
                'The part "%s" of a path is neither a text such as users nor a parameter: {name}, {id:int} or '
                . '{key:uuid}.',
                $part,
            ));
    }

    /**
     * Whether the parameter takes a part of the path of a request, once decoded. An integer has one writing: `007` is
     * not `7`. A text never holds a path: `..%2F..%2Fetc` reaches no route.
     */
    public function takes(string $part): bool
    {
        return match ($this->kind) {
            'int' => (string) (int) $part === $part && $part[0] !== '-',
            'uuid' => preg_match(self::UUID, $part) === 1,
            default => preg_match('#^[^/\\\\\p{Cc}]+\z#u', $part) === 1 && !in_array($part, ['.', '..'], true),
        };
    }

    public function isParameter(): bool
    {
        return $this->kind !== 'literal';
    }

    /**
     * The JSON schema of the parameter.
     *
     * @return array<string, int|string>
     */
    public function schema(): array
    {
        return match ($this->kind) {
            'int' => ['type' => 'integer', 'minimum' => 0],
            'uuid' => ['type' => 'string', 'format' => 'uuid'],
            default => ['type' => 'string'],
        };
    }
}
