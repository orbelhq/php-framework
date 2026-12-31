<?php

declare(strict_types=1);

namespace Orbel\Persistence\Connection;

use SensitiveParameter;

/** @internal */
final readonly class DatabaseCredentials
{
    public function __construct(public string $user, #[SensitiveParameter] public string $password) {}
}
