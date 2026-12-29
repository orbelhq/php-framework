<?php

declare(strict_types=1);

namespace Orbel\Http;

use Orbel\Validation\Fault;
use RuntimeException;

/**
 * RFC 9457.
 *
 * @internal
 */
final class Problem extends RuntimeException
{
    /** With the type `about:blank`, the title is the name of the status in RFC 9110. */
    /** The name of an unknown field comes from the caller, and is not always UTF-8. */
    private const int JSON = JSON_THROW_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE;

    private const array TITLES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        409 => 'Conflict',
        413 => 'Content Too Large',
        415 => 'Unsupported Media Type',
        422 => 'Unprocessable Content',
        500 => 'Internal Server Error',
    ];

    /**
     * @param key-of<self::TITLES> $status
     * @param list<Fault> $faults
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly int $status,
        public readonly string $errorCode,
        string $detail,
        private readonly array $faults = [],
        private readonly array $headers = [],
    ) {
        parent::__construct($detail);
    }

    /** @param list<Fault> $faults */
    public static function invalid(array $faults): self
    {
        return new self(422, 'invalid_input', 'The request is invalid.', $faults);
    }

    public static function internal(): self
    {
        return new self(500, 'internal', 'Something went wrong.');
    }

    public function response(): Response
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

        return new Response($this->status, $body, ['Content-Type' => 'application/problem+json', ...$this->headers]);
    }

    /** @return array<string, int|string|list<int|string>> */
    private static function fault(Fault $fault): array
    {
        return ['field' => $fault->field, 'code' => $fault->code, ...$fault->limits, 'message' => $fault->message];
    }
}
