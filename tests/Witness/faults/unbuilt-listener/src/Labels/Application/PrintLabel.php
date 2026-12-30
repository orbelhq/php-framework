<?php

declare(strict_types=1);

namespace Unbuilt\Labels\Application;

use Orbel\Application\Caller;

final readonly class PrintLabel
{
    public function __construct(private LabelPrinter $printer) {}

    public function run(Caller $caller, string $text): void
    {
        $this->printer->print($text);
    }
}
