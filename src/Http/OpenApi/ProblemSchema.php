<?php

declare(strict_types=1);

namespace Orbel\Http\OpenApi;

use Orbel\Validation\Schema\Schema;

/**
 * Describes every refusal: RFC 9457, with a stable `code` (H8).
 *
 * @internal
 */
final class ProblemSchema
{
    private const array TEXT = ['type' => 'string'];

    public static function written(): Schema
    {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'type' => self::TEXT,
                'title' => self::TEXT,
                'status' => ['type' => 'integer'],
                'code' => self::TEXT + ['description' => 'Compare this one: it never changes, and the sentences can.'],
                'detail' => self::TEXT,
                'errors' => ['type' => 'array', 'items' => self::fault()],
            ],
            'required' => ['type', 'title', 'status', 'code', 'detail'],
        ]);
    }

    /** What one field had wrong, with its limits when it has some. */
    private static function fault(): Schema
    {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'field' => self::TEXT,
                'code' => self::TEXT,
                'message' => self::TEXT,
                'min' => ['type' => 'integer'],
                'max' => ['type' => 'integer'],
                'choices' => ['type' => 'array', 'items' => ['type' => ['string', 'integer']]],
            ],
            'required' => ['field', 'code', 'message'],
        ]);
    }
}
