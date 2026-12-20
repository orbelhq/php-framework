<?php

declare(strict_types=1);

namespace Orbel\Http;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Builds `application/problem+json` responses (RFC 9457).
 */
final class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    private const TITLES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        409 => 'Conflict',
        412 => 'Precondition Failed',
        413 => 'Content Too Large',
        415 => 'Unsupported Media Type',
        421 => 'Misdirected Request',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable',
    ];

    public static function fromThrowable(Throwable $error, bool $debug): ResponseInterface
    {
        if ($error instanceof HttpException) {
            return self::response($error->status(), $error->getMessage(), $error->extensions(), $error->headers());
        }

        $trace = explode("\n", $error->getTraceAsString());
        $extensions = $debug ? ['exception' => $error::class, 'trace' => $trace] : [];

        return self::response(500, $debug ? $error->getMessage() : '', $extensions);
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

        $body = Json::encode($problem + $extensions);
        $headers = ['Content-Type' => self::CONTENT_TYPE] + $headers;

        return new Response($status, $headers, $body);
    }

    private static function title(int $status): string
    {
        return self::TITLES[$status] ?? 'Error';
    }
}
