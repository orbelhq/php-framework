<?php

declare(strict_types=1);

namespace Orbel\Notifications;

/** The devices of a person. A project that already keeps them writes this class in one of its `Infrastructure/`. */
interface PushAddresses
{
    /** @return list<PushAddress> */
    public function listByUser(string $userId): array;

    /** The company does not know this device any more. */
    public function forget(PushAddress $address): void;
}
