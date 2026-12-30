<?php

declare(strict_types=1);

namespace Accounts\Secrets\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class DecryptionFailed extends Conflict
{
    #[Override]
    protected $message = 'This value cannot be decrypted.';
}
