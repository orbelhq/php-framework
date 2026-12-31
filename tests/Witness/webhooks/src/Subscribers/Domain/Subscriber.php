<?php

declare(strict_types=1);

namespace Market\Subscribers\Domain;

use Orbel\Domain\AggregateRoot;

final class Subscriber extends AggregateRoot
{
    private function __construct(
        public readonly SubscriberId $id,
        public readonly string $url,
        public private(set) bool $isActive,
        public private(set) int $secretNumber,
    ) {}

    public static function add(SubscriberId $id, string $url): self
    {
        return new self($id, $url, isActive: true, secretNumber: 1);
    }

    public function renewSecret(): void
    {
        ++$this->secretNumber;
    }

    public function stop(): void
    {
        $this->isActive = false;
    }
}
