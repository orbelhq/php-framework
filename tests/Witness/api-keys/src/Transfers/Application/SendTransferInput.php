<?php

declare(strict_types=1);

namespace Payments\Transfers\Application;

final class SendTransferInput
{
    public int $amount;

    public ?string $reference = null;
}
