<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use Energy\Meters\Domain\MeterRepository;
use Orbel\Application\Caller;

final readonly class ChangeMeterState
{
    public function __construct(private MeterRepository $meters) {}

    public function run(Caller $caller, ChangeMeterStateInput $input): void
    {
        $meter = $this->meters->getMain();
        $meter->change($input->state);
        $this->meters->save($meter);
    }
}
