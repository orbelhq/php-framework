<?php

declare(strict_types=1);

namespace PlainPayments\Users\Application;

use Orbel\Application\View;
use PlainPayments\Users\Domain\UserId;

final readonly class UserView extends View
{
    public function __construct(public UserId $id) {}
}
