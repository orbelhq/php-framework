<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use LogicException;
use Orbel\Jobs\Listen;

/**
 * Gives a job of its own to each channel of a notification (B28).
 *
 * @internal
 */
final readonly class NotificationJobs
{
    /**
     * @param list<Listen> $listeners as the project wrote them
     * @return list<Listen>
     */
    public static function of(array $listeners): array
    {
        return array_merge(...array_map(self::jobsOf(...), $listeners));
    }

    public static function isOne(Listen $listener): bool
    {
        return is_subclass_of($listener->action, Notification::class);
    }

    /** @return non-empty-list<Listen> */
    private static function jobsOf(Listen $listener): array
    {
        if (self::isOne($listener)) {
            return array_map($listener->onChannel(...), NotificationChannels::of($listener->action));
        }

        return $listener->usefulSeconds === null ? [$listener] : throw new LogicException(
            "{$listener->action}: within() is for a notification, that is useless when it comes too late (B34).",
        );
    }
}
