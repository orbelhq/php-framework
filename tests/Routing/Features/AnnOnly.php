<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class AnnOnly implements Guard
{
    #[Override]
    public function allows(Caller $caller): bool
    {
        return $caller->id === 'ann';
    }
}
