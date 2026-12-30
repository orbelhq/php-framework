<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

final class WeighBreadInput
{
    public BreadId $breadId;

    public int $weight = 800;

    public string $flour;
}
