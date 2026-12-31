<?php

declare(strict_types=1);

namespace Payments\Transfers\Domain;

interface TransferRepository
{
    public function save(Transfer $transfer): void;
}
