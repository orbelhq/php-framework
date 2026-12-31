<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\View;

final readonly class KeyCount extends View
{
    public function __construct(public KeyTotal $count) {}
}
