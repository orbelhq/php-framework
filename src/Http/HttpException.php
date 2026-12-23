<?php

declare(strict_types=1);

namespace Orbel\Http;

use Deprecated;
use Exception;
use InvalidArgumentException;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/**
 * An error that maps to an HTTP status and is rendered as RFC 9457 problem details. Headers and extra
 * members are set before the `throw`:
 * `throw new HttpException(401, 'Sign in.')->headers(['WWW-Authenticate' => 'Basic realm="api"']);`
 *
 * A `401` without a challenge asks for a bearer token, and a `405` names the methods of the path in `Allow`
 * (RFC 9110 §15.5.2, §15.5.6).
 */
class HttpException extends RuntimeException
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
     * @param array<string, string> $headers
     */
    public function headers(array $headers): static
    {
        $this->headers = $headers;

        return $this;
    }

    /**
     * Whether a header was set, in any letter case.
     */
    public function hasHeader(string $name): bool
    {
        return array_key_exists(strtolower($name), array_change_key_case($this->headers));
    }

    /**
     * Other members of the problem document. `type`, the URI that names the problem, and `title`, what it is in a few
     * words, replace those of the status: `['type' => 'https://example.com/problems/out-of-stock']`.
     *
     * @param array<string, mixed> $extensions
     */
    public function extensions(array $extensions): static
    {
        $this->extensions = $extensions;

        return $this;
    }

    /**
     * Keeps the error that caused this one, read back by `getPrevious()`.
     *
     * @deprecated 3.x Will be removed in 4.0; pass $previous to the constructor instead.
     */
    #[Deprecated("removed in 4.0: give it to the constructor, new HttpException(503, 'Closed.', \$error)", '3.3')]
    public function causedBy(Throwable $cause): static
    {
        new ReflectionProperty(Exception::class, 'previous')->setValue($this, $cause);

        return $this;
    }
}
