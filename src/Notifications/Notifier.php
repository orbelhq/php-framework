<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Closure;
use LogicException;
use Orbel\Domain\ShortName;
use Orbel\Jobs\Listen;
use Orbel\Observability\Log;

/**
 * Sends what the notifications of a project say.
 *
 * @internal
 */
final readonly class Notifier
{
    /** @var array<string, Sender> by the method of the notifications */
    private array $senders;

    /**
     * @param Closure(class-string): object $build gives a company, the same one each time
     * @param ?Sender $otherwise for a channel of the core that no company carries
     * @param ?Sender $pushes null when no company carries them
     */
    public function __construct(
        private DeclaredChannels $channels,
        Closure $build,
        private ?Sender $otherwise,
        ?Sender $pushes = null,
    ) {
        $others = array_diff_key($channels->byMethod, [NotificationChannels::PUSH => true]);
        $this->senders = array_filter([NotificationChannels::PUSH => $pushes])
            + array_map(static fn(array $lines): Sender => new ProviderSender($lines, $build), $others);
    }

    /** @return Closure(mixed): void what to do with each message of this channel */
    public function sending(Listen $channel): Closure
    {
        $sender = $this->sender($channel);

        return static function (mixed $message) use ($sender): void {
            if ($message instanceof Message && $message->to !== null) {
                $sender->send($message, $message->to);
            } else {
                Log::info('notification.skipped', 'Nobody receives this message');
            }
        };
    }

    private function sender(Listen $channel): Sender
    {
        $method = $channel->method;

        foreach ($this->channels->byMethod[$method] ?? [] as $line) {
            foreach ($line->companies as $company) {
                NotificationChannels::refuseAnotherMessage($channel->action, $method, $company);
            }
        }

        return $this->senders[$method]
            ?? (NotificationChannels::isOfTheCore($method) ? $this->otherwise : null)
            ?? throw self::missingCompany($channel);
    }

    private static function missingCompany(Listen $channel): LogicException
    {
        $notification = ShortName::of($channel->action);
        [$line, $company] = match ($channel->method) {
            NotificationChannels::EMAIL => ['Channel::email(ResendEmail::class)', 'implements EmailProvider'],
            NotificationChannels::PUSH => ['Channel::push(FirebasePush::class)', 'implements PushProvider'],
            NotificationChannels::SMS => ['Channel::sms(OrangeSms::class)', 'implements SmsProvider'],
            default => ["Channel::add('{$channel->method}', …)", 'has a method send() that receives this message'],
        };
        $mailServer = $channel->method === NotificationChannels::EMAIL
            ? 'Give your mail server in EMAIL_URL, such as smtps://user:password@mail.example.com:465. Otherwise, write'
            : 'Write';

        return new LogicException(
            "{$notification} has {$channel->method}, and no company carries it. "
            . "{$mailServer} in src/Notifications/Infrastructure/Channels.php: {$line}; "
            . "The class goes in src/Notifications/Infrastructure/ and {$company} (B31).",
        );
    }
}
