<?php

declare(strict_types=1);

namespace Orbel\Mcp;

use Exception;

/**
 * An error of the protocol, with its JSON-RPC code. An error of a tool is a result instead, which the agent reads.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Refusal extends Exception
{
    /** The error codes of JSON-RPC 2.0, §5.1. */
    public const int PARSE_ERROR = -32700;

    public const int INVALID_REQUEST = -32600;

    public const int METHOD_NOT_FOUND = -32601;

    public const int INVALID_PARAMS = -32602;

    /** Those of the Model Context Protocol. */
    public const int HEADER_MISMATCH = -32020;

    public const int UNSUPPORTED_VERSION = -32022;

    /** @var array<string, mixed> more for the client to act on */
    private array $details = [];

    public function __construct(string $message, int $code, public readonly int $status = 400)
    {
        parent::__construct($message, $code);
    }

    /**
     * @param array<string, mixed> $details
     */
    public function with(array $details): self
    {
        $this->details = $details;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function error(): array
    {
        $error = ['code' => $this->getCode(), 'message' => $this->getMessage()];

        return $this->details === [] ? $error : $error + ['data' => $this->details];
    }
}
