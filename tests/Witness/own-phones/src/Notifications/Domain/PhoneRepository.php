<?php

declare(strict_types=1);

namespace Accounts\Notifications\Domain;

interface PhoneRepository
{
    public function save(Phone $phone): void;
}
