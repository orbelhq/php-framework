<?php

declare(strict_types=1);

namespace Orbel\Log;

use Stringable;
use Throwable;

/**
 * The `{name}` of a message, that the context value of this name replaces.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Placeholders
{
    /**
     * Replaces each `{name}` once, in one pass: a value that holds a placeholder is written as it is.
     *
     * @param array<mixed> $context
     */
    public static function fill(string $message, array $context): string
    {
        $placed = self::placed($message, $context);
        $names = array_map(static fn(int|string $key): string => '{' . $key . '}', array_keys($placed));

        return strtr($message, array_combine($names, array_map(self::text(...), $placed)));
    }

    /**
     * The values that no placeholder says all about: an exception still has its place, its causes and its calls.
     *
     * @param array<mixed> $context
     *
     * @return array<mixed>
     */
    public static function left(string $message, array $context): array
    {
        $isPlain = static fn(mixed $value): bool => !$value instanceof Throwable;

        return array_diff_key($context, array_filter(self::placed($message, $context), $isPlain));
    }

    /**
     * The message, where no placeholder takes an id of the request: a text of a client, `{request_id}
     * {"request_id":"forged"}`, would move it from the end of the line, where it is looked for.
     *
     * @param array<string, string> $ids
     */
    public static function without(string $message, array $ids): string
    {
        $names = array_keys($ids);
        $placeholder = static fn(string $name): string => '{' . $name . '}';
        $plain = static fn(string $name): string => '{ ' . $name . ' }';

        return str_replace(array_map($placeholder, $names), array_map($plain, $names), $message);
    }

    /**
     * @param array<mixed> $context
     *
     * @return array<mixed>
     */
    private static function placed(string $message, array $context): array
    {
        return array_filter(
            $context,
            static fn(mixed $value, int|string $key): bool => str_contains($message, '{' . $key . '}')
                && (is_scalar($value) || $value instanceof Stringable),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private static function text(mixed $value): string
    {
        return $value instanceof Throwable ? ThrowableContext::summary($value) : self::string($value);
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) || $value instanceof Stringable ? (string) $value : '';
    }
}
