<?php

declare(strict_types=1);

namespace Orbel\Http;

use Nyholm\Psr7\Response as HttpResponse;
use Orbel\Codec\Json;
use Psr\Http\Message\ResponseInterface;

/**
 * The success of a request in JSON, in one envelope: `{"data": ...}`, with `meta` for a page.
 */
final class JsonResponse
{
    /**
     * @param array<string, mixed> $meta what a client reads beside the data, such as the number of the page
     */
    public static function ok(mixed $body, array $meta = []): ResponseInterface
    {
        $document = ['data' => $body] + ($meta === [] ? [] : ['meta' => $meta]);

        return new HttpResponse(200, ['Content-Type' => 'application/json'], Json::encode($document));
    }

    public static function noContent(): ResponseInterface
    {
        return new HttpResponse(204);
    }
}
