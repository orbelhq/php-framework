<?php

declare(strict_types=1);

namespace Printshop\Printing\Application;

use Printshop\Printing\Domain\PrinterState;

final class ChangePrinterStateInput
{
    public PrinterState $state;
}
