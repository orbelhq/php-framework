<?php

declare(strict_types=1);

namespace Accounts\Notifications\Infrastructure;

use Accounts\Notifications\Domain\Phone;
use Accounts\Notifications\Domain\PhoneRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlPhoneRepository implements PhoneRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Phone $phone): void
    {
        $this->database->save('phones', $phone);
    }
}
