<?php

declare(strict_types=1);

namespace KeptText\PriceTexts\Application;

use Orbel\Application\Caller;

interface PriceTextQueries
{
    public function getPriceText(Caller $caller): PriceTextView;
}
