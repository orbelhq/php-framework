<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class DeliveryView extends View
{
    /**
     * @param list<Price> $prices
     * @param ?list<BoxView> $boxes
     */
    public function __construct(
        #[ListOf(Price::class)]
        public array $prices,
        #[ListOf(BoxView::class)]
        public ?array $boxes,
    ) {}
}
