<?php

declare(strict_types=1);

namespace Orbel\Http;

use Nyholm\Psr7\Response;
use Orbel\Log\ThrowableContext;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Builds `application/problem+json` responses (RFC 9457).
 */
final class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /**
     * The reason phrases of RFC 9110 §15; 428, 429, 431 and 511 of RFC 6585; 423, 424 and 507 of RFC 4918; 418 of
     * RFC 2324; 425 of RFC 8470; 451 of RFC 7725; 506 of RFC 2295; 508 of RFC 5842; and 510 of RFC 2774.
     */
    private const array TITLES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Content Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',
        418 => "I'm a teapot",
        421 => 'Misdirected Request',
        422 => 'Unprocessable Content',
        423 => 'Locked',
        424 => 'Failed Dependency',
        425 => 'Too Early',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        431 => 'Request Header Fields Too Large',
        451 => 'Unavailable For Legal Reasons',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',
        510 => 'Not Extended',
        511 => 'Network Authentication Required',
    ];

    public static function fromThrowable(Throwable $error, bool $debug): ResponseInterface
    {
        return $error instanceof HttpException
            ? self::response($error->status, $error->getMessage(), $error->extensions, $error->headers)
            : self::unexpected($error, $debug);
    }

    /**
     * A 500 that tells the error and its trace in debug only.
     */
    private static function unexpected(Throwable $error, bool $debug): ResponseInterface
    {
        $trace = ThrowableContext::trace($error);

        return $debug
            ? self::response(500, $error->getMessage(), ['exception' => $error::class, 'trace' => $trace])
            : self::response(500);
    }

    /**
     * @param array<string, mixed> $extensions
     * @param array<string, string> $headers
     */
    public static function response(
        int $status,
        string $detail = '',
        array $extensions = [],
        array $headers = [],
    ): ResponseInterface {
        $problem = ['type' => 'about:blank', 'title' => self::title($status), 'status' => $status];

        if ($detail !== '') {
            $problem['detail'] = $detail;
        }

        $body = Json::encodeAnyText($problem + $extensions);
        $headers = ['Content-Type' => self::CONTENT_TYPE] + $headers;

        return new Response($status, $headers, $body);
    }

    /**
     * The reason phrase of the status. A status without one takes the phrase of the first status of its class, as a
     * client treats it (RFC 9110 §15): `499` is a `Bad Request`, `599` an `Internal Server Error`.
     */
    private static function title(int $status): string
    {
        return self::TITLES[$status] ?? self::TITLES[$status - $status % 100] ?? 'Internal Server Error';
    }
}
