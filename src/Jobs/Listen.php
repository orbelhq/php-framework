<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Clock\Duration;
use Orbel\Domain\ShortName;

final class Listen
{
    /** @internal */
    public private(set) int $delaySeconds = 0;

    /** @internal */
    public private(set) bool $keepsOrder = true;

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
}
