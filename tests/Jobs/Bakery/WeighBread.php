<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use LogicException;
use Orbel\Application\Caller;

final readonly class WeighBread
{
    public function run(Caller $caller, WeighBreadInput $input): void
    {
        if ($input->weight < 1) {
            throw new LogicException("{$input->breadId->value}, of {$input->flour}, weighs {$input->weight} g.");
        }
    }
}
