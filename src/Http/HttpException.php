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
        public readonly int $status,
        string $detail = '',
        public readonly array $extensions = [],
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($detail, $status, $previous);
    }
}
