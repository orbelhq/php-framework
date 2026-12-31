<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class ReceiptTooRecent extends Conflict
{
    #[Override]
    protected $message = 'A receipt is archived after one year.';
}
