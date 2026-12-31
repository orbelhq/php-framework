<?php

declare(strict_types=1);

namespace App\Subscribers\Domain;

use Orbel\Domain\AggregateRoot;

final class Subscriber extends AggregateRoot
{
    private function __construct(
        public readonly SubscriberId $id,
        public readonly WebhookAddress $url,
        public private(set) int $secretNumber,
        public private(set) bool $isActive,
    ) {}

    public static function add(SubscriberId $id, WebhookAddress $url): self
    {
        return new self($id, $url, secretNumber: 1, isActive: true);
    }

    public function stop(): void
    {
        $this->isActive = false;
    }
}
