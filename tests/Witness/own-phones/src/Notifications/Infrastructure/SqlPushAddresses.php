<?php

declare(strict_types=1);

namespace Accounts\Notifications\Infrastructure;

use Accounts\Notifications\Domain\Phone;
use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushAddresses;
use Orbel\Persistence\Database;
use Orbel\Persistence\Reads;
use Orbel\Persistence\Row;
use Override;

final readonly class SqlPushAddresses implements PushAddresses
{
    public function __construct(private Database $database, private Reads $reads) {}

    #[Override]
    public function listByUser(string $userId): array
    {
        return array_map(
            static fn(Row $row): PushAddress => new PushAddress(
                $row->text('device_id'),
                $row->isEmpty('provider') ? null : $row->text('provider'),
            ),
            $this->reads->rows('SELECT device_id, provider FROM phones WHERE user_id = ?', $userId),
        );
    }

    #[Override]
    public function forget(PushAddress $address): void
    {
        $phone = $this->database->get(Phone::class, 'FROM phones WHERE device_id = ?', $address->deviceId);
        $this->database->remove('phones', $phone);
    }
}
