<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\View;

final readonly class ProfileView extends View
{
    public function __construct(public string $id) {}
}
