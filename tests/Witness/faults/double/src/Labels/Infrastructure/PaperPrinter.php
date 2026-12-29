<?php

declare(strict_types=1);

namespace Double\Labels\Infrastructure;

use Double\Labels\Application\LabelPrinter;
use Override;

final readonly class PaperPrinter implements LabelPrinter
{
    #[Override]
    public function print(): string
    {
        return 'printed';
    }
}
