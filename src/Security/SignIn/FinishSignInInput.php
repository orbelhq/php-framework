<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/** @internal */
final class FinishSignInInput
{
    public string $mfaToken;

    public string $code;
}
