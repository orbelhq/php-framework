<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Orbel\Application\View;

final readonly class GeneratedPasswordView extends View
{
    public function __construct(public string $password) {}
}
