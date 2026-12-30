<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use JsonException;
use stdClass;

/** @internal */
final class Body
{
    public static function read(Request $request, int $maxBytes): stdClass
    {
        $text = self::text($request, $maxBytes);

        if ($text === '') {
            return new stdClass();
        }

        if (preg_match('#\Aapplication/json\s*(?:;|\z)#i', $request->header('Content-Type')) !== 1) {
            throw new Problem(415, 'unsupported_media_type', 'The body must be application/json.');
        }

        return self::json($text);
    }

    /** @throws Problem when it is too large, or when the caller did not finish it */
    public static function text(Request $request, int $maxBytes): string
    {
        $announced = $request->header('Content-Length');

        // The caller is told before it sends everything.
        if (strlen($announced) > 18 || (int) $announced > $maxBytes) {
            throw self::tooLarge();
        }

        $text = ($request->body)($maxBytes + 1);

        return strlen($text) > $maxBytes ? throw self::tooLarge() : $text;
    }

    private static function json(string $text): stdClass
    {
        try {
            return JsonBody::read($text);
        } catch (JsonException) {
            throw new Problem(
                400,
                'invalid_json',
                'The body must be one JSON object, in UTF-8, that says each field once and has 64 levels at most.',
            );
        }
    }

    private static function tooLarge(): Problem
    {
        return new Problem(413, 'too_large', 'The body is too large.');
    }
}
