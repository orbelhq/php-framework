<?php

declare(strict_types=1);

namespace Orbel\Http;

use Nyholm\Psr7\Response as HttpResponse;
use Orbel\Codec\Json;
use Orbel\Domain\NotFoundException;
use Orbel\Domain\RefusedException;
use Orbel\Domain\TakenException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Builds `application/problem+json` responses (RFC 9457).
 */
final class ProblemDetails
{
    public const string CONTENT_TYPE = 'application/problem+json';

    /** The status of the errors that a business rule throws: they name none. */
    private const array DOMAIN_STATUSES = [
        RefusedException::class => 409,
        NotFoundException::class => 404,
        TakenException::class => 422,
    ];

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

    /**
     * @param array{instance?: string} $instance what names the request, {@see RequestId::instance()}
     */
    public static function fromThrowable(Throwable $error, bool $debug, array $instance = []): ResponseInterface
    {
        $status = self::status($error);

        return match (true) {
            $error instanceof HttpException => self::refusal($error, $instance),
            $error instanceof TakenException => self::response($status, 'The request is invalid.', [
                'errors' => [$error->field => [$error->getMessage()]],
            ] + $instance),
            default => self::response($status, $status < 500 || $debug ? $error->getMessage() : '', $instance),
        };
    }

    /**
     * @param array{instance?: string} $instance that of the error, if it has one, stays
     */
    private static function refusal(HttpException $error, array $instance): ResponseInterface
    {
        $response = self::response($error->status, $error->getMessage(), $error->extensions + $instance);

        foreach ($error->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $error->status === 401 && !$error->hasHeader('WWW-Authenticate')
            ? $response->withHeader('WWW-Authenticate', 'Bearer')
            : $response;
    }

    /**
     * The status that answers an error: its own, that of an error of the domain, or `500` for an unexpected one.
     */
    public static function status(Throwable $error): int
    {
        $isA = static fn(int $status, string $class): bool => $error instanceof $class;

        return $error instanceof HttpException
            ? $error->status
            : array_find(self::DOMAIN_STATUSES, $isA) ?? 500;
    }

    /**
     * @param array<string, mixed> $extensions other members of the document, such as `errors`; `type` and `title`
     *     replace those of the status, and nothing replaces its `status` nor its `detail`
     */
    public static function response(int $status, string $detail = '', array $extensions = []): ResponseInterface
    {
        $problem = ['type' => 'about:blank', 'title' => self::title($status), 'status' => $status];

        if ($detail !== '') {
            $problem['detail'] = $detail;
        }

        $named = array_filter(array_intersect_key($extensions, ['type' => true, 'title' => true]), is_string(...));
        $body = Json::encodeAnyText(array_replace($problem, $named) + $extensions);

        return new HttpResponse($status, ['Content-Type' => self::CONTENT_TYPE], $body);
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
