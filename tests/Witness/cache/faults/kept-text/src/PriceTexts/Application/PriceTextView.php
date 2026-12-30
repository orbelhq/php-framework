<?php

declare(strict_types=1);

namespace KeptText\PriceTexts\Application;

use Orbel\Application\View;

final readonly class PriceTextView extends View
{
    public function __construct(public string $text) {}
}
