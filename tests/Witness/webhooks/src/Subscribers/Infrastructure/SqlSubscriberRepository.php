<?php

declare(strict_types=1);

namespace Market\Subscribers\Infrastructure;

use Market\Subscribers\Domain\Subscriber;
use Market\Subscribers\Domain\SubscriberId;
use Market\Subscribers\Domain\SubscriberRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlSubscriberRepository implements SubscriberRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(SubscriberId $id): Subscriber
    {
        return $this->database->get(Subscriber::class, 'FROM subscribers WHERE id = ?', $id);
    }

    #[Override]
    public function save(Subscriber $subscriber): void
    {
        $this->database->save('subscribers', $subscriber);
    }
}
