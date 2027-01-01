<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

use Orbel\Validation\Fault;
use RuntimeException;

/**
 * RFC 9457.
 *
 * @internal
 */
final class Problem extends RuntimeException
{
    /** The name of an unknown field comes from the caller, and is not always UTF-8. */
    private const int JSON = JSON_THROW_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE;

    /** With the type `about:blank`, the title is the name of the status in RFC 9110. */
    private const array TITLES = [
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
        422 => 'Unprocessable Content',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable',
    ];

    private const array ABOUT_INPUT = [400, 413, 422];

    /**
     * @param key-of<self::TITLES> $status
     * @param list<Fault> $faults
     * @param array<string, string> $headers
     * @param string $reason what only the logs say
     */
    public function __construct(
        private readonly int $status,
        public readonly string $errorCode,
        string $detail,
        private readonly array $faults = [],
        private readonly array $headers = [],
        private readonly string $reason = '',
    ) {
        parent::__construct($detail);
    }

    /** @param list<Fault> $faults */
    public static function invalid(array $faults): self
    {
        return new self(422, 'invalid_input', 'The request is invalid.', $faults);
    }

    /** The status 401 asks for this header (RFC 9110, section 11.6.1). */
    public static function unauthenticated(string $detail, string $reason = ''): self
    {
        $headers = ['WWW-Authenticate' => 'Bearer'];

        return new self(401, 'unauthenticated', $detail, headers: $headers, reason: $reason);
    }

    /** One sentence for all the reasons: a stranger learns nothing (J62). */
    public static function notSignedIn(string $reason = ''): self
    {
        return self::unauthenticated('Sign in to use this address.', $reason);
    }

    public static function tooLarge(): self
    {
        return new self(413, 'too_large', 'The body is too large.');
    }

    public static function tooMany(string $code, string $sentence, int $secondsLeft): self
    {
        return new self(429, $code, $sentence, headers: ['Retry-After' => (string) $secondsLeft]);
    }

    /** Another request, or the database itself, is in the way for a moment. */
    public static function busy(): self
    {
        $detail = 'The service cannot answer now. Try again in a moment.';

        return new self(503, 'busy', $detail, headers: ['Retry-After' => '1']);
    }

    /** Another service does not work, and nothing was done. */
    public static function unavailable(int $retryAfter): self
    {
        $detail = 'Another service does not answer now. Try again later.';

        return new self(503, 'service_unavailable', $detail, headers: ['Retry-After' => (string) $retryAfter]);
    }

    public static function internal(): self
    {
        return new self(500, 'internal', 'Something went wrong.');
    }

    public function isAboutInput(): bool
    {
        return in_array($this->status, self::ABOUT_INPUT, true);
    }

    /** @return list<string> without the names that the caller invented: they could hold anything */
    public function knownWrongFields(): array
    {
        $known = array_filter($this->faults, static fn(Fault $fault): bool => !$fault->isUnknownField());

        return array_values(array_unique(array_column($known, 'field')));
    }

    public function response(): OutgoingResponse
    {
        $content = [
            'type' => 'about:blank',
            'title' => self::TITLES[$this->status],
            'status' => $this->status,
            'code' => $this->errorCode,
            'detail' => $this->getMessage(),
        ];

        if ($this->faults !== []) {
            $content['errors'] = array_map(self::fault(...), $this->faults);
        }

        $body = json_encode($content, self::JSON);

        $headers = ['Content-Type' => 'application/problem+json', ...$this->headers];

        return new OutgoingResponse($this->status, $body, $headers, $this->errorCode, reason: $this->reason);
    }

    /** @return array<string, int|string|list<int|string>> */
    private static function fault(Fault $fault): array
    {
        return ['field' => $fault->field, 'code' => $fault->code, ...$fault->limits, 'message' => $fault->message];
    }
}
