<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Clock\Duration;
use Orbel\Domain\ShortName;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Isolation;

final class Listen
{
    private const int LONGEST_TIMEOUT = 900;

    /** @internal */
    public private(set) int $delaySeconds = 0;

    /** @internal */
    public private(set) bool $keepsOrder = true;

    /** @internal */
    public private(set) int $timeoutSeconds = 60;

    /** @internal */
    public private(set) int $statementSeconds = Engine::STATEMENT_SECONDS;

    /** @internal the usual time of a call when there is none */
    public private(set) ?int $callSeconds = null;

    /** @internal */
    public private(set) ?int $mostAtOnce = null;

    /** @internal */
    public private(set) bool $isInTransaction = true;

    /** @internal */
    public private(set) Isolation $isolation = Isolation::ReadCommitted;

    /** @internal the short name of the action */
    public readonly string $name;

    /**
     * @param class-string $action
     * @param string $domain the one that listens: each one keeps its own order
     */
    private function __construct(
        /** @internal */
        public readonly string $event,
        /** @internal */
        public readonly string $action,
        /** @internal */
        public readonly string $domain,
    ) {
        $this->name = ShortName::of($action);
    }

    /**
     * `Listen::to('OrderPlaced', WriteReceipt::class)`: the action runs soon after each event that has this name.
     *
     * @param class-string $action
     */
    public static function to(string $event, string $action): self
    {
        $file = ListenerCollector::opened($action);
        $listener = new self($event, $action, $file->domain);
        $file->add($listener);

        return $listener;
    }

    /** `->after('24 hours')`: the action runs later, and does not wait for the events before this one. */
    public function after(string $duration): self
    {
        $this->delaySeconds = Duration::inSeconds($duration) ?? throw new LogicException(
            "{$this->action}: write after() as '10 minutes', '24 hours' or '3 days' (F1).",
        );
        $this->keepsOrder = false;

        return $this;
    }

    /** Does not wait for the events before this one. Otherwise, one that fails keeps the next ones waiting. */
    public function anyOrder(): self
    {
        $this->keepsOrder = false;

        return $this;
    }

    /** `->timeout('10 minutes')`: 15 minutes at most. Cut a longer work into parts. */
    public function timeout(string $duration): self
    {
        $seconds = Duration::inSeconds($duration);

        if ($seconds === null || $seconds > self::LONGEST_TIMEOUT) {
            throw new LogicException(
                "{$this->action}: write timeout() as '2 minutes', 15 minutes at most. Cut a longer work (F12).",
            );
        }

        $this->timeoutSeconds = $seconds;
        $this->callSeconds = $seconds;
        $this->statementSeconds = $seconds;

        return $this;
    }

    /** `->concurrency(5)`: five at the same time at most, on all the servers together. */
    public function concurrency(int $jobs): self
    {
        if ($jobs < 1) {
            throw new LogicException("{$this->action}: concurrency() accepts 1 or more (F18).");
        }

        $this->mostAtOnce = $jobs;

        return $this;
    }

    /** Two of these jobs never decide on what the other one is changing. */
    public function serializable(): self
    {
        $this->isolation = Isolation::Serializable;

        return $this->refuseIsolationAlone();
    }

    /** For an action that calls a service. It stores with a `UnitOfWork`, and can run twice after a crash. */
    public function outsideTransaction(): self
    {
        $this->isInTransaction = false;

        return $this->refuseIsolationAlone();
    }

    private function refuseIsolationAlone(): self
    {
        if (!$this->isInTransaction && $this->isolation === Isolation::Serializable) {
            throw new LogicException(
                "{$this->action}: ->serializable() is for a transaction, and ->outsideTransaction() has none (T14).",
            );
        }

        return $this;
    }
}
