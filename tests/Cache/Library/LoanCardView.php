<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache\Library;

use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Decimal\Decimal;
use Orbel\Domain\ListOf;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Routing\Library\Price;
use Orbel\Tests\Routing\Library\Shelf;

/** One field of each kind that a view can show. */
final readonly class LoanCardView extends View
{
    /** @param list<TitleView> $titles */
    public function __construct(
        public BoxId $id,
        public Shelf $shelf,
        public Price $price,
        public Decimal $weight,
        public float $rate,
        public CrateState $state,
        public DateTimeImmutable $lentAt,
        public TitleView $main,
        #[ListOf(TitleView::class)]
        public array $titles,
        public ShelfMark $mark,
        public ?string $note,
        public bool $isLate,
    ) {}
}
