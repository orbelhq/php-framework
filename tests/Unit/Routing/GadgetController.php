<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use LogicException;

final class GadgetController
{
    public function show(): GadgetResource
    {
        throw new LogicException('Only its return type is read.');
    }

    public function memo(): MemoResource
    {
        throw new LogicException('Only its return type is read.');
    }

    public function part(): PartResource
    {
        throw new LogicException('Only its return type is read.');
    }
}
