<?php

declare(strict_types=1);

namespace Energy\Invoices\Domain;

use Orbel\Domain\AggregateRoot;
use RuntimeException;

final class Invoice extends AggregateRoot
{
    private function __construct(
        public readonly InvoiceId $id,
        public private(set) bool $isBlocked,
        public private(set) int $reminderCount,
    ) {}

    public static function write(bool $isBlocked): self
    {
        return new self(InvoiceId::new(), $isBlocked, 0);
    }

    public function unblock(): void
    {
        $this->isBlocked = false;
    }

    /** The checks want a failure here, and not a refusal. */
    public function remind(): void
    {
        if ($this->isBlocked) {
            throw new RuntimeException('The invoice is blocked.');
        }

        ++$this->reminderCount;
    }
}
