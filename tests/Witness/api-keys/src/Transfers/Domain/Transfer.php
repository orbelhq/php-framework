<?php

declare(strict_types=1);

namespace Payments\Transfers\Domain;

use Orbel\Domain\AggregateRoot;
use Payments\Transfers\Domain\Errors\EmptyTransfer;

final class Transfer extends AggregateRoot
{
    private function __construct(
        public readonly TransferId $id,
        public readonly string $userId,
        public readonly int $amount,
    ) {}

    public static function send(TransferId $id, string $userId, int $amount): self
    {
        EmptyTransfer::when($amount < 1);

        return new self($id, $userId, $amount);
    }
}
