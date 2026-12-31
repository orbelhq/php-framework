<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Closure;
use LogicException;
use Orbel\Application\UnitOfWork;
use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushAddresses;
use Override;
use RuntimeException;

/** The devices of one person, that only a transaction can change. */
final class KeptDevices implements PushAddresses, UnitOfWork
{
    private bool $isInATransaction = false;

    /** @param list<PushAddress> $devices */
    public function __construct(public private(set) array $devices) {}

    #[Override]
    public function listByUser(string $userId): array
    {
        return $userId === 'ada' ? $this->devices : [];
    }

    #[Override]
    public function forget(PushAddress $address): void
    {
        if (!$this->isInATransaction) {
            throw new LogicException('No transaction is open.');
        }

        if ($address->deviceId === 'stuck') {
            throw new RuntimeException('Not forgotten.');
        }

        $this->devices = array_values(array_filter(
            $this->devices,
            static fn(PushAddress $one): bool => $one !== $address,
        ));
    }

    #[Override]
    public function run(Closure $work): mixed
    {
        $this->isInATransaction = true;

        try {
            return $work();
        } finally {
            $this->isInATransaction = false;
        }
    }
}
