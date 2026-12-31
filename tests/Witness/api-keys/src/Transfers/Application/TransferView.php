<?php

declare(strict_types=1);

namespace Payments\Transfers\Application;

use Orbel\Application\View;
use Payments\Transfers\Domain\TransferId;

final readonly class TransferView extends View
{
    public function __construct(public TransferId $id, public int $amount) {}
}
