<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Accounts\Users\Domain\UserId;
use Orbel\Application\View;

final readonly class UserView extends View
{
    public function __construct(public UserId $id) {}
}
