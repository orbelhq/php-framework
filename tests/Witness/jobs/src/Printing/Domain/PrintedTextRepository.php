<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

interface PrintedTextRepository
{
    public function nextPlace(PageId $pageId): int;

    public function save(PrintedText $printedText): void;
}
