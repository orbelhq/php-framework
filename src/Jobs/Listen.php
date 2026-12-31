<?php

declare(strict_types=1);

namespace Orbel\Jobs;

use LogicException;
use Orbel\Clock\Duration;

final class Listen extends DeclaredJob
{
    /** @internal */
    public private(set) int $delaySeconds = 0;

    /** @internal */
    public private(set) bool $keepsOrder = true;

    /**
     * `Listen::to('OrderPlaced', WriteReceipt::class)`: the action runs soon after each event that has this name.
     *
     * @param class-string $action
     */
    public static function to(string $event, string $action): self
    {
        $file = JobCollector::opened($action);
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

    /** `->within('1 hour')`: gives up a notification that could not leave in this time after its event. */
    public function within(string $duration): self
    {
        $this->usefulSeconds = Duration::inSeconds($duration) ?? throw new LogicException(
            "{$this->action}: write within() as '10 minutes', '1 hour' or '3 days' (B34).",
        );

        return $this;
    }

    /**
     * The job of one channel of a notification. It has its own tries, and only waits for the earlier messages of this
     * channel (B28, F24).
     *
     * @internal
     * @param string $method such as `toSms`
     */
    public function onChannel(string $method): self
    {
        if ($this->usefulSeconds !== null && $this->usefulSeconds <= $this->delaySeconds) {
            throw new LogicException("{$this->action}: with this after(), it is always too late for within() (B34).");
        }

        $channel = clone $this;
        $channel->method = $method;
        $channel->name = "{$this->name}.{$method}";
        $channel->domain = "{$this->domain}.{$method}";

        return $channel->outsideTransaction();
    }

    /** Does not wait for the events before this one. Otherwise, one that fails keeps the next ones waiting. */
    public function anyOrder(): self
    {
        $this->keepsOrder = false;

        return $this;
    }
}
