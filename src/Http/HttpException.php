<?php

declare(strict_types=1);

namespace Orbel\Http;

use RuntimeException;
use Throwable;

/**
 * An error that maps to an HTTP status and is rendered as RFC 9457 problem details.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, mixed> $extensions extra members added to the problem document
     * @param array<string, string> $headers headers added to the error response
     */
    public function __construct(
        private readonly int $status,
        string $detail = '',
        private readonly array $extensions = [],
        private readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($detail, $status, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function extensions(): array
    {
        return $this->extensions;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }
}
