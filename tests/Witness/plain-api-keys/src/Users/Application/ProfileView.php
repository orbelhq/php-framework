<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Application\View;

final readonly class ProfileView extends View
{
    public function __construct(public string $id) {}
}
