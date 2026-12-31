<?php

declare(strict_types=1);

namespace Accounts\Notifications\Application;

final class KeepPhoneInput
{
    public string $deviceId;

    public ?string $provider = null;
}
