<?php

declare(strict_types=1);

namespace FeatureInput\Quotes\Application;

final readonly class OldQuoteInput
{
    public function __construct(public string $reference) {}
}
