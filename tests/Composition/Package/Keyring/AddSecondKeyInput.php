<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

final class AddSecondKeyInput
{
    public string $mfaToken;

    public string $code;
}
