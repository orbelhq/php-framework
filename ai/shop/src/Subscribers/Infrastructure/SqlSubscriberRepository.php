<?php

declare(strict_types=1);

namespace App\Subscribers\Infrastructure;

use App\Subscribers\Domain\Subscriber;
use App\Subscribers\Domain\SubscriberId;
use App\Subscribers\Domain\SubscriberRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlSubscriberRepository implements SubscriberRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getAny(SubscriberId $id): Subscriber
    {
        return $this->database->get(Subscriber::class, 'FROM subscribers WHERE id = ?', $id);
    }

    #[Override]
    public function save(Subscriber $subscriber): void
    {
        $this->database->save('subscribers', $subscriber);
    }
}
