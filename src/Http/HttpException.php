<?php

declare(strict_types=1);

namespace Orbel\Http;

use Exception;
use InvalidArgumentException;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * An error that maps to an HTTP status and is rendered as RFC 9457 problem details. Headers, extra members and the
 * cause are set before the `throw`:
 * `throw new HttpException(401, 'Sign in.')->headers(['WWW-Authenticate' => 'Bearer']);`
 */
class HttpException extends RuntimeException
{
    /** @var array<string, mixed> extra members added to the problem document */
    public private(set) array $extensions = [];

    /** @var array<string, string> headers added to the error response */
    public private(set) array $headers = [];

    /**
     * @throws InvalidArgumentException when the status is no error, outside 400 to 599: return a response instead
     */
    public function __construct(public readonly int $status, string $detail = '')
    {
        if ($status < 400 || $status > 599) {
            throw new InvalidArgumentException(
                sprintf('An HttpException takes a status from 400 to 599: %d given.', $status),
            );
        }

        parent::__construct($detail, $status);
    }

    /**
     * @param array<string, string> $headers
     */
    public function headers(array $headers): static
    {
        $this->headers = $headers;

        return $this;
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public function extensions(array $extensions): static
    {
        $this->extensions = $extensions;

        return $this;
    }

    /**
     * Keeps the error that caused this one, read back by `getPrevious()`.
     */
    public function causedBy(Throwable $cause): static
    {
        new ReflectionProperty(Exception::class, 'previous')->setValue($this, $cause);

        return $this;
    }
}
