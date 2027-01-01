<?php

declare(strict_types=1);

namespace Witness\Previews\Application;

use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class OfficeOnly implements Guard
{
    #[Override]
    public function allows(Caller $caller): bool
    {
        return $caller->address === '203.0.113.7';
    }
}
