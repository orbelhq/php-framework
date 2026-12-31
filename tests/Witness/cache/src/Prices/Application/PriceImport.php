<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

interface PriceImport
{
    /** Refused while another import runs. */
    public function runAlone(int $seconds): void;
}
