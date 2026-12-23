<?php

declare(strict_types=1);

namespace Orbel\Http;

use JsonException;
use Orbel\Codec\Json;
use Orbel\Filesystem\Blocks;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The JSON that a client sends: its media type, its size and its shape are checked before it is read.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class JsonBody
{
    /** The largest JSON body read unless the route sets another limit: 128 KiB. */
    public const int MAX_BODY = 131_072;

    private const string MEDIA_TYPE = '#^application/(?!(json|merge)-patch\+)([\w.-]+\+)?json\s*(;|\z)#i';

    /** A quoted parameter: its text alone, or nothing when it could pass for another parameter. */
    private const string QUOTED = '/"(?:([^";]*)|[^"]*)"/';

    /** US-ASCII is UTF-8 too. */
    private const string OTHER_CHARSET = '/;\s*charset\s*=\s*(?!(?:utf-?8|us-ascii)\s*(?:;|\z))/i';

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
     * @throws HttpException 413 when the body is larger, 415 when it is compressed or in another charset
     */
    public static function body(ServerRequestInterface $request, int $limit = self::MAX_BODY): string
    {
        self::refuseEncoding($request);
        $body = Blocks::head($request->getBody(), $limit + 1);

        if (strlen($body) > $limit) {
            throw new HttpException(413, sprintf('The request body is larger than %d bytes.', $limit));
        }

        return $body;
    }

    /**
     * Refuses a body that is compressed, or that names another charset than UTF-8: it would be read wrong, or refused
     * with a reason that hides the real one.
     *
     * @throws HttpException 415
     */
    public static function refuseEncoding(ServerRequestInterface $request): void
    {
        self::refuseCoding($request);
        $type = (string) preg_replace(self::QUOTED, '$1', $request->getHeaderLine('Content-Type'));

        if (preg_match(self::OTHER_CHARSET, $type) === 1) {
            throw new HttpException(415, 'Send the body in UTF-8.');
        }
    }

    /**
     * Refuses a body with a `Content-Encoding`, and says which one is read: none (RFC 9110 §12.5.3, §15.5.16).
     *
     * @throws HttpException 415
     */
    private static function refuseCoding(ServerRequestInterface $request): void
    {
        if (!in_array(strtolower($request->getHeaderLine('Content-Encoding')), ['', 'identity'], true)) {
            throw new HttpException(415, 'Send the body without a Content-Encoding.')
                ->headers(['Accept-Encoding' => 'identity']);
        }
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
            return Json::parseInput($body);
        } catch (JsonException $error) {
            throw new HttpException(400, $error->getCode() === JSON_ERROR_DEPTH
                ? sprintf('The request body nests more than %d arrays or objects.', Json::MAX_DEPTH)
                : 'The request body is not valid JSON.');
        }
    }
}
