<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use LogicException;

final class SampleController
{
    public function thing(): ThingResource
    {
        throw new LogicException('Only its return type is read.');
    }

    public function profile(): ProfileCardResource
    {
        throw new LogicException('Only its return type is read.');
    }
}
