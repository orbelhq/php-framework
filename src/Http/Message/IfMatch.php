<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Orbel\Validation\Fault;

/** @internal */
final class IfMatch
{
    public static function read(Request $request): ?int
    {
        if (!in_array($request->method, ['PATCH', 'DELETE'], true)) {
            return null;
        }

        $given = $request->header('If-Match');

        if ($given === '') {
            throw new Problem(
                428,
                'version_required',
                'Send in If-Match the ETag that you read, so that nobody loses a change.',
            );
        }

        if (preg_match('/\A"(\d{1,18})"\z/', $given, $part) !== 1) {
            $fault = new Fault('If-Match', 'wrong_format', 'must be the ETag that you read, such as "3"');

            throw Problem::invalid([$fault]);
        }

        return (int) $part[1];
    }
}
