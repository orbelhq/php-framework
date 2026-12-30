<?php

declare(strict_types=1);

namespace Witness\Trials\Application;

use Orbel\Application\Caller;
use Orbel\Observability\Log;

final readonly class ReceiveContact
{
    public function run(Caller $caller, ContactInput $input): void
    {
        Log::debug('contact.received', 'Contact received', ['contact.length' => mb_strlen($input->contact)]);
    }
}
