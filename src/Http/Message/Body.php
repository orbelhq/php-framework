<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Generator;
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

        return self::json($text, $maxBytes);
    }

    public static function text(Request $request, int $maxBytes): string
    {
        $text = '';

        // A list of all the pieces would take the memory of the body a second time.
        foreach (self::pieces($request, $maxBytes) as $piece) {
            $text .= $piece;
        }

        return $text;
    }

    /**
     * @return Generator<string>
     * @throws Problem when it is too large, or when the caller did not finish it
     */
    public static function pieces(Request $request, int $maxBytes): Generator
    {
        self::refuseAnnouncedAbove($maxBytes, $request);

        try {
            yield from $request->body->pieces($maxBytes);
        } catch (UnfinishedBody $error) {
            throw new Problem(400, 'invalid_json', $error->getMessage());
        }
    }

    /** The caller is told before it sends everything. */
    public static function refuseAnnouncedAbove(int $maxBytes, Request $request): void
    {
        $announced = $request->header('Content-Length');

        if (strlen($announced) > 18 || (int) $announced > $maxBytes) {
            throw Problem::tooLarge();
        }
    }

    private static function json(string $text, int $maxBytes): stdClass
    {
        try {
            JsonValues::refuseTooMany($maxBytes, $text, JsonBody::DEEPEST);

            return JsonBody::read($text);
        } catch (JsonException) {
            throw new Problem(
                400,
                'invalid_json',
                'The body must be one JSON object, in UTF-8, that says each field once and has 64 levels at most.',
            );
        }
    }
}
