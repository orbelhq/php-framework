<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

final class MoveKeyInput
{
    public string $email;

    public string $newEmail;

    public string $authorization = '';
}
