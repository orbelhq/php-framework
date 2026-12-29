<?php

declare(strict_types=1);

namespace Circle\Labels\Application;

use Orbel\Application\Caller;

final readonly class PrintLabel
{
    public function __construct(private LeftHand $printer) {}

    public function run(Caller $caller): LabelView
    {
        return new LabelView($this->printer->print());
    }
}
