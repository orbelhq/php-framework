<?php

declare(strict_types=1);

namespace FeatureAnswer\Quotes\Application;

use Orbel\Application\View;

final readonly class OldQuoteView extends View
{
    public function __construct(public string $edition) {}
}
