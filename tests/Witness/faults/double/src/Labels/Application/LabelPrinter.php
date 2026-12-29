<?php

declare(strict_types=1);

namespace Double\Labels\Application;

interface LabelPrinter
{
    public function print(): string;
}
