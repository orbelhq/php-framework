<?php

declare(strict_types=1);

namespace Missing\Labels\Application;

interface LabelPrinter
{
    public function print(): string;
}
