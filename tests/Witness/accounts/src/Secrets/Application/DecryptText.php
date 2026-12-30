<?php

declare(strict_types=1);

namespace Accounts\Secrets\Application;

use Accounts\Secrets\Domain\Errors\DecryptionFailed;
use Orbel\Application\Caller;
use Orbel\Security\Crypt;
use Orbel\Security\DecryptionFailed as UnreadableValue;

final readonly class DecryptText
{
    public function run(Caller $caller, DecryptTextInput $input): TextView
    {
        try {
            return new TextView(Crypt::decrypt($input->encrypted));
        } catch (UnreadableValue) {
            throw new DecryptionFailed();
        }
    }
}
