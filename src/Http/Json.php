<?php

declare(strict_types=1);

namespace Orbel\Http;

use JsonException;
use Nyholm\Psr7\Response as HttpResponse;
use Orbel\Domain\Page;
use Orbel\Filesystem\Blocks;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Pure helpers that turn data into JSON responses. Successful bodies use one envelope: `{"data": ...}`.
 */
final class Json
{
    /** The largest JSON body read unless the route sets another limit: 128 KiB. */
    public const int MAX_BODY = 131_072;

    /** The most arrays and objects that the JSON of a client may nest: deeper ones serve attacks only. */
    public const int MAX_DEPTH = 32;

    private const string MEDIA_TYPE
        = '#^application/(?!(json|merge)-patch\+)([\w.-]+\+)?json\s*(;|\z)#i';

    private const int FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    public static function ok(mixed $body): ResponseInterface
    {
        $document = $body instanceof Page
            ? ['data' => $body->rows, 'meta' => $body->meta()]
            : ['data' => $body];

        return new HttpResponse(200, ['Content-Type' => 'application/json'], self::encode($document));
    }

    public static function noContent(): ResponseInterface
    {
        return new HttpResponse(204);
    }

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
     * Whether the request says its body is `application/json` or a `+json` type. The two patch formats are not read:
     * their fields are not those of the resource (RFC 6902), or their `null` removes one (RFC 7396). A looser match
     * would accept `text/plain; json`, which a web page of another site can send without a CORS preflight.
     */
    public static function sentBy(ServerRequestInterface $request): bool
    {
        return preg_match(self::MEDIA_TYPE, trim($request->getHeaderLine('Content-Type'))) === 1;
    }

    /**
     * The body of a request, up to a limit in bytes: a larger one is never read whole.
     *
     * @throws HttpException 413 when the body is larger, 415 when it is compressed
     */
    public static function body(ServerRequestInterface $request, int $limit = self::MAX_BODY): string
    {
        self::refuseCoding($request);
        $body = Blocks::head($request->getBody(), $limit + 1);

        if (strlen($body) > $limit) {
            throw new HttpException(413, sprintf('The request body is larger than %d bytes.', $limit));
        }

        return $body;
    }

    /**
     * Refuses a body with a `Content-Encoding`, and says which one is read: none (RFC 9110 §12.5.3, §15.5.16).
     *
     * @throws HttpException 415
     */
    public static function refuseCoding(ServerRequestInterface $request): void
    {
        if (!in_array(strtolower($request->getHeaderLine('Content-Encoding')), ['', 'identity'], true)) {
            throw new HttpException(415, 'Send the body without a Content-Encoding.')
                ->headers(['Accept-Encoding' => 'identity']);
        }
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
     * Decodes the JSON that a client sent, with objects as arrays.
     *
     * @throws JsonException when the text is not JSON, or nests more than `MAX_DEPTH` arrays and objects
     */
    public static function parseInput(string $json): mixed
    {
        // json_decode() refuses the level that it is given: 33 takes 32 levels.
        return json_decode($json, true, self::MAX_DEPTH + 1, JSON_THROW_ON_ERROR);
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

    /**
     * Decodes a request body, which must be a JSON object: a list such as `[1, 2]` has no field to validate.
     *
     * @return array<mixed>
     *
     * @throws HttpException 400 when the body is not a JSON object, or is nested too deep
     */
    public static function decodeBody(string $body): array
    {
        $value = self::parseBody($body);

        return is_array($value) && str_starts_with(ltrim($body, " \t\n\r"), '{')
            ? $value
            : throw new HttpException(400, 'The request body must be a JSON object.');
    }

    /**
     * @throws HttpException 400 when the body is not valid JSON, or is nested too deep
     */
    private static function parseBody(string $body): mixed
    {
        try {
            return self::parseInput($body);
        } catch (JsonException $error) {
            throw new HttpException(400, $error->getCode() === JSON_ERROR_DEPTH
                ? sprintf('The request body nests more than %d arrays or objects.', self::MAX_DEPTH)
                : 'The request body is not valid JSON.');
        }
    }
}
