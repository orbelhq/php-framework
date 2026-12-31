<?php

declare(strict_types=1);

namespace App\Users\Application;

use App\Users\Domain\UserId;
use Orbel\Application\View;

final readonly class UserView extends View
{
    public function __construct(public UserId $id) {}
}
