<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

final class SignInWithKeyInput
{
    public string $door;

    public string $code;

    public ?string $newPassword = null;
}
