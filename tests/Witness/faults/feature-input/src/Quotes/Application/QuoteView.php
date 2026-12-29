<?php

declare(strict_types=1);

namespace FeatureInput\Quotes\Application;

use Orbel\Application\View;

final readonly class QuoteView extends View
{
    public function __construct(public string $version) {}
}
