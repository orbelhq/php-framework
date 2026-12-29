<?php

declare(strict_types=1);

namespace FeatureInput\Quotes\Application;

use Orbel\Application\Caller;

final readonly class OldQuote
{
    public function run(Caller $caller, OldQuoteInput $input): QuoteView
    {
        return new QuoteView($input->reference);
    }
}
