<?php

declare(strict_types=1);

namespace Orbel\Mcp;

/**
 * The answer to a request, and the HTTP status that goes with it.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Answer
{
    /**
     * @param array<string, mixed> $message
     */
    private function __construct(public int $status, public array $message) {}

    /**
     * @param array<string, mixed> $result
     */
    public static function result(int|string $id, array $result): self
    {
        return new self(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    public static function refusal(int|string|null $id, Refusal $refusal): self
    {
        return new self($refusal->status, ['jsonrpc' => '2.0', 'id' => $id, 'error' => $refusal->error()]);
    }
}
