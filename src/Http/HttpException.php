<?php

declare(strict_types=1);

namespace Orbel\Http;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * An error that maps to an HTTP status and is rendered as RFC 9457 problem details. It never changes: headers and extra
 * members are given to a copy, before the `throw`:
 * `throw new HttpException(401, 'Sign in.')->withHeaders(['WWW-Authenticate' => 'Basic realm="api"']);`
 *
 * A `401` without a challenge asks for a bearer token, and a `405` names the methods of the path in `Allow`
 * (RFC 9110 §15.5.2, §15.5.6).
 */
final class HttpException extends RuntimeException
{
    /** @var array<string, mixed> extra members added to the problem document */
    public private(set) array $extensions = [];

    /** @var array<string, string> headers added to the error response */
    public private(set) array $headers = [];

    /**
     * @param Throwable|null $previous the error that caused this one, which the log shows
     *
     * @throws InvalidArgumentException when the status is no error, outside 400 to 599: return a response instead
     */
    public function __construct(public readonly int $status, string $detail = '', ?Throwable $previous = null)
    {
        if ($status < 400 || $status > 599) {
            throw new InvalidArgumentException(
                sprintf('An HttpException takes a status from 400 to 599: %d given.', $status),
            );
        }

        parent::__construct($detail, $status, $previous);
    }

    /**
     * The same error with these headers too. One that it already has takes the new value.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return $this->with(array_replace($this->headers, $headers), $this->extensions);
    }

    /**
     * Whether a header was set, in any letter case.
     */
    public function hasHeader(string $name): bool
    {
        return array_key_exists(strtolower($name), array_change_key_case($this->headers));
    }

    /**
     * The same error with these members of the problem document too. `type`, the URI that names the problem, and
     * `title`, what it is in a few words, replace those of the status:
     * `['type' => 'https://example.com/problems/out-of-stock']`.
     *
     * @param array<string, mixed> $extensions
     */
    public function withExtensions(array $extensions): self
    {
        return $this->with($this->headers, array_replace($this->extensions, $extensions));
    }

    /**
     * PHP clones no exception: the new one keeps the file and the line of this one, which the log shows.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $extensions
     */
    private function with(array $headers, array $extensions): self
    {
        $error = new self($this->status, $this->getMessage(), $this->getPrevious());
        $error->headers = $headers;
        $error->extensions = $extensions;
        $error->file = $this->file;
        $error->line = $this->line;

        return $error;
    }
}
