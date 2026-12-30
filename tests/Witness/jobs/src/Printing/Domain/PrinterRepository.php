<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

interface PrinterRepository
{
    public function getOnly(): Printer;

    /** Holds nothing, so that several texts are printed at the same time. */
    public function currentState(): PrinterState;

    public function save(Printer $printer): void;
}
