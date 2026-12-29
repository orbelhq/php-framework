<?php

declare(strict_types=1);

namespace Missing\Labels\Application;

use Orbel\Application\Caller;

final readonly class PrintLabel
{
    public function __construct(private LabelPrinter $printer) {}

    public function run(Caller $caller): LabelView
    {
        return new LabelView($this->printer->print());
    }
}
