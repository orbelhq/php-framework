<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;

/**
 * Answers the few addresses that no route holds, before anything is asked of the caller.
 *
 * @internal
 */
final readonly class DirectAnswers
{
    /** @param ?string $documentation null when nobody reads it: its address is then an unknown one */
    public function __construct(private Readiness $readiness, private ?string $documentation) {}

    /** @return ?OutgoingResponse null for any other address */
    public function to(Request $request): ?OutgoingResponse
    {
        return match ($request->path) {
            '/health/live' => new OutgoingResponse(204),
            '/health/ready' => $this->readiness->answer(),
            '/openapi.json' => $this->documentation(),
            default => null,
        };
    }

    private function documentation(): ?OutgoingResponse
    {
        return $this->documentation === null
            ? null
            : new OutgoingResponse(200, $this->documentation, ['Content-Type' => 'application/json']);
    }
}
