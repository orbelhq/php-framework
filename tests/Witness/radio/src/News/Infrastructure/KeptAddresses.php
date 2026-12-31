<?php

declare(strict_types=1);

namespace Radio\News\Infrastructure;

use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushAddresses;
use Override;

/** This project already knew the devices of its readers. */
final readonly class KeptAddresses implements PushAddresses
{
    #[Override]
    public function listByUser(string $userId): array
    {
        return [new PushAddress("phone of {$userId}")];
    }

    #[Override]
    public function forget(PushAddress $address): void {}
}
