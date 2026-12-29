<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use SensitiveParameter;

/** @internal */
final readonly class Login
{
    public function __construct(public string $user, #[SensitiveParameter] public string $password) {}
}
