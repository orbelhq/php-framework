<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/** A device that receives pushes. */
final readonly class PushAddress
{
    /** @param ?string $provider such as `apns` for `ApnsPush`, and nothing when the project has one company */
    public function __construct(public string $deviceId, public ?string $provider = null) {}
}
