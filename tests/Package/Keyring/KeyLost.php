<?php

declare(strict_types=1);

namespace Orbel\Tests\Package\Keyring;

final readonly class KeyLost
{
    public function __construct(public string $userId) {}
}
