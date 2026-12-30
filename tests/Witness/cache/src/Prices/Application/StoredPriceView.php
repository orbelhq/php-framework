<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\View;
use Pricing\Prices\Domain\PriceId;

final readonly class StoredPriceView extends View
{
    public function __construct(public PriceId $id) {}
}
