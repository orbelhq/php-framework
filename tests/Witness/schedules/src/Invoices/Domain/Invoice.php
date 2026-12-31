<?php

declare(strict_types=1);

namespace Energy\Invoices\Domain;

use Energy\Invoices\Domain\Errors\InvoiceCancelled;
use Orbel\Domain\AggregateRoot;
use RuntimeException;

final class Invoice extends AggregateRoot
{
    private function __construct(
        public readonly InvoiceId $id,
        public private(set) bool $isBlocked,
        public readonly bool $isCancelled,
        public private(set) int $reminderCount,
    ) {}

    public static function write(InvoiceId $id, bool $isBlocked, bool $isCancelled): self
    {
        return new self($id, $isBlocked, $isCancelled, 0);
    }

    public function unblock(): void
    {
        $this->isBlocked = false;
    }

    /** The checks want a refusal for a cancelled invoice, and a failure for a blocked one. */
    public function remind(): void
    {
        InvoiceCancelled::when($this->isCancelled);

        if ($this->isBlocked) {
            throw new RuntimeException('The invoice is blocked.');
        }

        ++$this->reminderCount;
    }
}
