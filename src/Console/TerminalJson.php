<?php

declare(strict_types=1);

namespace Orbel\Console;

use JsonException;

/**
 * JSON for a terminal, with its slashes and its zero fractions kept: every character outside ASCII, and DEL, is
 * written as `\uXXXX`, so that no control character of a value, such as a path of an OpenAPI document, reaches the
 * terminal. A program that reads it gets the same value.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class TerminalJson
{
    /**
     * @throws JsonException when the value holds text that is no UTF-8
     */
    public static function encode(mixed $value): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

        return strtr(json_encode($value, $flags), ["\x7f" => '\u007f']);
    }
}
