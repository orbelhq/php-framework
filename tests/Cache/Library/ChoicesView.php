<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache\Library;

use DateTimeInterface;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

/** Each field can be empty, so what cannot be read must not look empty. */
final readonly class ChoicesView extends View
{
    /** @param ?list<TitleView> $titles */
    public function __construct(
        public int|string|null $code = null,
        public mixed $anything = null,
        public ?DateTimeInterface $at = null,
        public ?int $stock = null,
        #[ListOf(TitleView::class)]
        public ?array $titles = null,
    ) {}
}
