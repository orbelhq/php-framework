<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Closure;
use LogicException;
use Orbel\Notifications\Push\PushCompanies;

/**
 * The lines of the file `Channels.php` of a project.
 *
 * @internal
 */
final class DeclaredChannels
{
    /** `Channel::sms(…)` is a whole instruction, so a line finds here the file that is open. */
    private static ?self $open = null;

    /** @var array<string, non-empty-list<Channel>> by the method of the notifications */
    public private(set) array $byMethod = [];

    /** @param Closure(): mixed $file */
    public static function in(Closure $file): self
    {
        $reading = new self();
        self::$open = $reading;

        try {
            $file();
        } finally {
            self::$open = null;
        }

        array_walk($reading->byMethod, self::refuseUnclearLines(...));

        return $reading;
    }

    public static function opened(): self
    {
        return self::$open ?? throw new LogicException(
            'A channel is declared in src/Notifications/Infrastructure/Channels.php. '
            . 'The core reads it at the start (B31).',
        );
    }

    /**
     * Without a line for the e-mails, the mail server of the project carries them.
     *
     * @param class-string<EmailProvider> $mailServer
     */
    public function withMailServer(string $mailServer): self
    {
        if (isset($this->byMethod[NotificationChannels::EMAIL])) {
            return $this;
        }

        return self::in(function () use ($mailServer): void {
            array_walk_recursive($this->byMethod, static fn(Channel $line) => self::opened()->add($line));
            Channel::email($mailServer);
        });
    }

    public function add(Channel $channel): void
    {
        $this->byMethod[$channel->method][] = $channel;
    }

    /** @return ?PushCompanies null when the project sends no push */
    public function pushCompanies(): ?PushCompanies
    {
        $line = $this->byMethod[NotificationChannels::PUSH][0] ?? null;

        return $line === null ? null : PushCompanies::of($line->companies);
    }

    /** @param non-empty-list<Channel> $lines the ones of the same channel */
    private static function refuseUnclearLines(array $lines, string $method): void
    {
        $last = array_pop($lines);

        if (!$last->isForEverybody()) {
            throw new LogicException(
                "Channels.php: the last line of {$method} has no forPrefix(), so it takes all the other numbers (B38).",
            );
        }

        if (array_any($lines, static fn(Channel $line): bool => $line->isForEverybody())) {
            $or = $method === NotificationChannels::SMS
                ? ', or say with forPrefix() which phone numbers the first one takes'
                : '';

            throw new LogicException(
                "Channels.php: two lines carry {$method}. Put their classes on one line{$or} (B31).",
            );
        }
    }
}
