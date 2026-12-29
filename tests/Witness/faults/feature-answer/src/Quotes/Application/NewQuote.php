<?php

declare(strict_types=1);

namespace FeatureAnswer\Quotes\Application;

use Orbel\Application\Caller;

final readonly class NewQuote
{
    public function run(Caller $caller): QuoteView
    {
        return new QuoteView('new');
    }
}
