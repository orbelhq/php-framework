<?php

declare(strict_types=1);

namespace Orbel\Console;

use InvalidArgumentException;

/**
 * Follows the `$ref` of an OpenAPI document that point inside it, such as `#/components/schemas/Book`, for
 * `make:api`: a reference to another file, or one that leads nowhere, stops the command before it writes anything.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class LocalReference
{
    /** References that lead to references: a cycle stops there. */
    private const int MAX_HOPS = 8;

    private const string LOCAL = '#/';

    /**
     * @param array<array-key, mixed> $document
     */
    public function __construct(private array $document) {}

    /**
     * The node that a `$ref` names, through each reference that it names in turn; any other node as it is.
     *
     * @throws InvalidArgumentException when a reference is not of the document, names nothing, or goes past 8
     */
    public function resolved(mixed $node): mixed
    {
        return $this->followed($node, 0);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function followed(mixed $node, int $hops): mixed
    {
        $reference = self::reference($node);

        return is_string($reference) ? $this->followed($this->target($reference, $hops), $hops + 1) : $node;
    }

    private static function reference(mixed $node): mixed
    {
        return is_array($node) ? $node['$ref'] ?? null : null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function target(string $reference, int $hops): mixed
    {
        return $this->pointed($reference, $hops) ?? throw self::unfollowed($reference);
    }

    /**
     * The node that a reference of the document points to, such as `#/components/schemas/Book`; null when there is
     * none, or when it is not of the document or comes after too many.
     */
    private function pointed(string $reference, int $hops): mixed
    {
        $followed = $hops < self::MAX_HOPS && str_starts_with($reference, self::LOCAL);
        $tokens = explode('/', rawurldecode(substr($reference, strlen(self::LOCAL))));

        return $followed ? array_reduce(array_map(self::decoded(...), $tokens), self::at(...), $this->document) : null;
    }

    /**
     * The value at the key of a JSON object; null when there is none, or the node is no object.
     */
    public static function at(mixed $node, string $key): mixed
    {
        return is_array($node) ? $node[$key] ?? null : null;
    }

    private static function unfollowed(string $reference): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'make:api cannot follow the reference %s: it reads the references inside the document, such as '
                . '"#/components/schemas/Book", at most %d deep. Nothing was written.',
            TerminalJson::encode($reference),
            self::MAX_HOPS,
        ));
    }

    /**
     * A token of a JSON pointer (RFC 6901): `~1` is a `/` and `~0` a `~`. The fragment was percent-decoded before it
     * was split, so `%2F` separates two tokens.
     */
    private static function decoded(string $token): string
    {
        return str_replace(['~1', '~0'], ['/', '~'], $token);
    }
}
