<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Server\Callers;
use Orbel\Http\Server\IncomingRequest;
use Override;

/** Believes everybody. */
final readonly class DoorCallers implements Callers
{
    public function __construct(private string $userId) {}

    #[Override]
    public function findUserId(IncomingRequest $request): string
    {
        return $this->userId;
    }
}
