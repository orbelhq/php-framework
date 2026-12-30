<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Orbel\Application\Caller;
use Printshop\Printing\Domain\PrinterRepository;

final readonly class ChangePrinterState
{
    public function __construct(private PrinterRepository $printers) {}

    public function run(Caller $caller, ChangePrinterStateInput $input): void
    {
        $printer = $this->printers->getOnly();
        $printer->change($input->state);
        $this->printers->save($printer);
    }
}
