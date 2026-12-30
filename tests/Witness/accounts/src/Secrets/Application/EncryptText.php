<?php

declare(strict_types=1);

namespace Accounts\Secrets\Application;

use Orbel\Application\Caller;
use Orbel\Security\Crypt;

final readonly class EncryptText
{
    public function run(Caller $caller, EncryptTextInput $input): EncryptedView
    {
        return new EncryptedView(Crypt::encrypt($input->text));
    }
}
