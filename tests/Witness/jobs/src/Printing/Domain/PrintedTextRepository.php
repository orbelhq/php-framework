<?php

declare(strict_types=1);

namespace Printshop\Printing\Domain;

interface PrintedTextRepository
{
    public function get(PrintedTextId $id): PrintedText;

    public function nextPlace(PageId $pageId): int;

    public function save(PrintedText $printedText): void;
}
