<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use Orbel\Validation\Length;

/** @internal */
final class RegisterDeviceInput
{
    #[Length(1, 255)]
    public string $deviceId;

    public ?string $provider = null;

    public string $authorization;
}
