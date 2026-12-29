<?php

declare(strict_types=1);

namespace FeatureAnswer\Quotes\Application;

use Orbel\Application\Caller;

final readonly class OldQuote
{
    public function run(Caller $caller): OldQuoteView
    {
        return new OldQuoteView('old');
    }
}
