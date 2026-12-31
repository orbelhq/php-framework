<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Clock\Duration;
use Orbel\Domain\ShortName;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Isolation;

/** What a project says about an action that no caller asks for. */
abstract class DeclaredJob
{
    private const int LONGEST_TIMEOUT = 900;

    /** @internal */
    public private(set) int $timeoutSeconds = 60;

    /** @internal */
    public private(set) int $statementSeconds = Engine::STATEMENT_SECONDS;

    /** @internal */
    public protected(set) ?int $mostAtOnce = null;

    /** @internal */
    public private(set) bool $isInTransaction = true;

    /** @internal */
    public private(set) Isolation $isolation = Isolation::ReadCommitted;

    /** @internal how long after its event it is still useful, `null` when it always is */
    public protected(set) ?int $usefulSeconds = null;

    /** @internal the short name of the action */
    public protected(set) string $name;

    /** @internal */
    public protected(set) string $method = 'run';

    /** @param class-string $action */
    protected function __construct(
        /** @internal what asks for it, in the queue */
        public protected(set) string $event,
        /** @internal */
        public readonly string $action,
        /** @internal */
        public protected(set) string $domain,
    ) {
        $this->name = ShortName::of($action);
    }

    /** @internal */
    public function actionMethod(): ActionMethod
    {
        return ActionMethod::of($this->action, $this->method);
    }

    /** `->timeout('10 minutes')`: 15 minutes at most. Cut a longer work into parts. */
    public function timeout(string $duration): static
    {
        $seconds = Duration::inSeconds($duration);

        if ($seconds === null || $seconds > self::LONGEST_TIMEOUT) {
            throw new LogicException(
                "{$this->action}: write timeout() as '2 minutes', 15 minutes at most. Cut a longer work (F12).",
            );
        }

        $this->timeoutSeconds = $seconds;
        $this->statementSeconds = $seconds;

        return $this;
    }

    /** `->concurrency(5)`: five at the same time at most, on all the servers together. */
    public function concurrency(int $jobs): static
    {
        if ($jobs < 1) {
            throw new LogicException("{$this->action}: concurrency() accepts 1 or more (F18).");
        }

        $this->mostAtOnce = $jobs;

        return $this;
    }

    /** Two of these jobs never decide on what the other one is changing. */
    public function serializable(): static
    {
        $this->isolation = Isolation::Serializable;

        return $this->refuseIsolationAlone();
    }

    /** For an action that calls a service. It stores with a `UnitOfWork`, and can run twice after a crash. */
    public function outsideTransaction(): static
    {
        $this->isInTransaction = false;

        return $this->refuseIsolationAlone();
    }

    private function refuseIsolationAlone(): static
    {
        if (!$this->isInTransaction && $this->isolation === Isolation::Serializable) {
            throw new LogicException(
                "{$this->action}: ->serializable() is for a transaction, and ->outsideTransaction() has none (T14).",
            );
        }

        return $this;
    }
}
