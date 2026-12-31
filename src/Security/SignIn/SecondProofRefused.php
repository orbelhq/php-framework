<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use RuntimeException;

/** @internal */
final class SecondProofRefused extends RuntimeException
{
    public function __construct(public readonly SecondProofRefusal $refusal, string $message)
    {
        parent::__construct($message);
    }
}
