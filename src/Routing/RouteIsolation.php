<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Persistence\Isolation;

/** What the other requests can change in the database while this one runs. */
trait RouteIsolation
{
    /** @internal */
    public private(set) Isolation $isolation = Isolation::ReadCommitted;

    /** @internal */
    public private(set) bool $readsCopy = false;

    /** @internal */
    public private(set) bool $isInTransaction;

    /** @internal */
    public private(set) bool $checksIfMatch = true;

    /** Two of these writes never decide on what the other one is changing. */
    public function serializable(): self
    {
        $this->accept($this->isInTransaction, '->serializable() is for a write in a transaction (T14)');
        $this->isolation = Isolation::Serializable;

        return $this;
    }

    /** All that this read asks sees the same moment. */
    public function repeatableRead(): self
    {
        $this->accept($this->isRead, '->repeatableRead() is for a read (T14)');
        $this->isolation = Isolation::RepeatableRead;

        return $this;
    }

    /** The copy of the database is a little late: a thing that was just created can be missing. */
    public function fromReplica(): self
    {
        $this->accept($this->isRead, '->fromReplica() is for a read (D13)');
        $this->readsCopy = true;

        return $this;
    }

    /** For an action that calls a service. It stores with a `UnitOfWork`. */
    public function outsideTransaction(): self
    {
        $isUsualWrite = $this->isInTransaction && $this->isolation === Isolation::ReadCommitted;
        $this->accept(
            $this->method === 'POST' && $isUsualWrite,
            '->outsideTransaction() is for a POST that writes, without ->serializable() (T15)',
        );
        $this->isInTransaction = false;

        return $this;
    }

    /**
     * For the addresses of the core, where nothing is written over.
     *
     * @internal
     */
    public function withoutIfMatch(): self
    {
        $this->checksIfMatch = false;

        return $this;
    }

    private function accept(bool $isRight, string $rule): void
    {
        if (!$isRight) {
            throw new LogicException("{$this->path}: {$rule}.");
        }
    }
}
