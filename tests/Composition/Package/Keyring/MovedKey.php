<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\View;

final readonly class MovedKey extends View
{
    public function __construct(public string $leftEmail, public bool $isByPassword) {}
}
