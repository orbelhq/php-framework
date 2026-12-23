<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * Follows the `$ref` of an OpenAPI document that point inside it, such as `#/components/schemas/Book`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class LocalReference
{
    /** References that lead to references: a cycle stops there. */
    private const int MAX_HOPS = 8;

    /**
     * @param array<array-key, mixed> $document
     */
    public function __construct(private array $document) {}

    /**
     * The part that a `$ref` names, through each reference that it names in turn; any other part as it is.
     *
     * @throws InvalidArgumentException when a reference is not of the document, names nothing, or goes too far
     */
    public function resolved(mixed $part): mixed
    {
        $reference = self::at($part, '$ref');

        for ($hops = 0; $hops < self::MAX_HOPS && is_string($reference); ++$hops) {
            $part = $this->target($reference);
            $reference = self::at($part, '$ref');
        }

        return is_string($reference) ? throw self::refused($reference) : $part;
    }

    /**
     * The value at the key of a JSON object; null when there is none, or the part is no object.
     */
    public static function at(mixed $part, string $key): mixed
    {
        return is_array($part) ? $part[$key] ?? null : null;
    }

    /**
     * The part at a JSON pointer (RFC 6901), where `~1` is a `/` and `~0` a `~`.
     */
    private function target(string $reference): mixed
    {
        $tokens = explode('/', rawurldecode($reference));
        $isLocal = array_shift($tokens) === '#';
        $names = array_map(
            static fn(string $token): string => str_replace(['~1', '~0'], ['/', '~'], $token),
            $tokens,
        );

        return ($isLocal ? array_reduce($names, self::at(...), $this->document) : null)
            ?? throw self::refused($reference);
    }

    private static function refused(mixed $reference): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'the reference %s leads nowhere in the document, or to itself',
            TerminalJson::encode($reference),
        ));
    }
}
