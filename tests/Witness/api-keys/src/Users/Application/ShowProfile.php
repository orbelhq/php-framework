<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\Caller;

final readonly class ShowProfile
{
    public function run(Caller $caller): ProfileView
    {
        return new ProfileView($caller->id);
    }
}
