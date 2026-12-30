<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class TwoReadingsView extends View
{
    /** @param list<PriceView> $prices */
    public function __construct(#[ListOf(PriceView::class)] public array $prices) {}
}
