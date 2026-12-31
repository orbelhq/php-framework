<?php

declare(strict_types=1);

namespace Accounts\Notifications\Application;

use Accounts\Notifications\Domain\Phone;
use Accounts\Notifications\Domain\PhoneId;
use Accounts\Notifications\Domain\PhoneRepository;
use Orbel\Application\Caller;

final readonly class KeepPhone
{
    public function __construct(private PhoneRepository $phones) {}

    public function run(Caller $caller, KeepPhoneInput $input): void
    {
        $this->phones->save(Phone::keep(PhoneId::new(), $caller->id, $input->deviceId, $input->provider));
    }
}
