<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\View;
use Payments\Users\Domain\UserId;

final readonly class UserView extends View
{
    public function __construct(public UserId $id) {}
}
