<?php

declare(strict_types=1);

namespace Unbuilt\Labels\Application;

interface LabelPrinter
{
    public function print(string $text): void;
}
