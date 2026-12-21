<?php

declare(strict_types=1);

namespace Orbel\Http;

use JsonException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Pure helpers that turn data into JSON responses. Successful bodies use one envelope: `{"data": ...}`.
 */
final class Json
{
    public const int MAX_BODY = 1_048_576;

    private const string MEDIA_TYPE = '#^application/([\w.-]+\+)?json\s*(;|\z)#i';

    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    public static function ok(mixed $data, int $status = 200): ResponseInterface
    {
        $body = $data instanceof Paginated
            ? ['data' => self::normalize($data->items), 'meta' => $data->meta()]
            : ['data' => self::normalize($data)];

        return new Response($status, ['Content-Type' => 'application/json'], self::encode($body));
    }

    public static function created(mixed $data): ResponseInterface
    {
        return self::ok($data, 201);
    }

    public static function noContent(): ResponseInterface
    {
        return new Response(204);
    }

    /**
     * @throws JsonException when the value cannot be encoded
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /**
     * Whether the request says its body is `application/json` or a `+json` type. A looser match would accept
     * `text/plain; json`, which a web page of another site can send without a CORS preflight.
     */
    public static function sentBy(ServerRequestInterface $request): bool
    {
        return preg_match(self::MEDIA_TYPE, trim($request->getHeaderLine('Content-Type'))) === 1;
    }

    /**
     * The body of a request, 1 MB at most: a larger one is never read whole.
     *
     * @throws HttpException 413 when the body is larger
     */
    public static function body(ServerRequestInterface $request): string
    {
        $stream = $request->getBody();
        $body = '';

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        while (!$stream->eof() && strlen($body) <= self::MAX_BODY) {
            $body .= $stream->read(8192);
        }

        if (strlen($body) > self::MAX_BODY) {
            throw new HttpException(413, 'The request body is larger than 1 MB.');
        }

        return $body;
    }

    /**
     * @return array<mixed>
     *
     * @throws HttpException when the body is not a JSON object or array
     */
    public static function decode(string $json): array
    {
        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'The request body is not valid JSON.');
        }

        if (!is_array($value)) {
            throw new HttpException(400, 'The request body must be a JSON object.');
        }

        return $value;
    }

    /**
     * Decodes a request body, which must be a JSON object: a list such as `[1, 2]` has no field to validate.
     *
     * @return array<mixed>
     *
     * @throws HttpException when the body is not a JSON object
     */
    public static function decodeObject(string $json): array
    {
        $value = self::decode($json);

        if (!str_starts_with(ltrim($json, " \t\n\r"), '{')) {
            throw new HttpException(400, 'The request body must be a JSON object.');
        }

        return $value;
    }

    private static function normalize(mixed $data): mixed
    {
        if ($data instanceof Resource) {
            return $data->toArray();
        }

        if (is_array($data)) {
            return array_map(self::normalize(...), $data);
        }

        return $data;
    }
}
