<?php

declare(strict_types=1);

namespace Orbel\Codec;

use JsonException;

/**
 * JSON written and read one way everywhere: a mistake is an exception, and an object is an array but in the JSON
 * of a client.
 */
final class Json
{
    /** The most arrays and objects that the JSON of a client may nest: deeper ones serve attacks only. */
    public const int MAX_DEPTH = 32;

    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @throws JsonException when the value cannot be encoded
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /**
     * Encodes a value whose text may not be UTF-8, such as the message of an error of the system: `\u{FFFD}` stands
     * for each byte that is not.
     *
     * @throws JsonException when the value cannot be encoded
     */
    public static function encodeAnyText(mixed $value): string
    {
        return json_encode($value, self::FLAGS | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Decodes any JSON value, with objects as arrays.
     *
     * @throws JsonException when the text is not JSON
     */
    public static function parse(string $json): mixed
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Decodes the JSON that a client sent, with objects as objects: `{"0": "a"}` is no list, and `{}` is not `[]`.
     *
     * @throws JsonException when the text is not JSON, or nests more than `MAX_DEPTH` arrays and objects
     */
    public static function parseInput(string $json): mixed
    {
        // json_decode() refuses the level that it is given: 33 takes 32 levels.
        return json_decode($json, false, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
    }

    /**
     * Decodes a JSON object or array, such as a response body or a file.
     *
     * @return array<mixed>
     *
     * @throws JsonException when the text is not JSON, or JSON of another type
     */
    public static function decode(string $json): array
    {
        $value = self::parse($json);

        return is_array($value) ? $value : throw new JsonException('The JSON is not an object or an array.');
    }
}
