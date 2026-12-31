<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use LogicException;
use Orbel\Http\Client\LoadBalancing;

/** Says which companies carry the messages, in `src/Notifications/Infrastructure/Channels.php`. */
final class Channel
{
    /** The international form (E.164) begins with the country, and never with a zero. */
    private const string PREFIX = '/\A\+[1-9]\d{0,14}\z/';

    /** @internal */
    public private(set) LoadBalancing $balancing;

    /** @var list<string> */
    private array $prefixes = [];

    /** @param non-empty-list<class-string> $companies */
    private function __construct(
        /** @internal the method of the notifications, such as `toSms` */
        public readonly string $method,
        /** @internal */
        public readonly array $companies,
    ) {
        $this->balancing = LoadBalancing::between($companies);
    }

    /**
     * `Channel::email(ResendEmail::class)`: this company carries the e-mails, and `EMAIL_URL` has no use.
     *
     * @param class-string<EmailProvider> $company
     * @param class-string<EmailProvider> ...$others
     */
    public static function email(string $company, string ...$others): self
    {
        return self::ofTheCore(NotificationChannels::EMAIL, EmailProvider::class, [$company, ...array_values($others)]);
    }

    /**
     * `Channel::sms(OrangeSms::class, TwilioSms::class)`: each company has its turn.
     *
     * @param class-string<SmsProvider> $company
     * @param class-string<SmsProvider> ...$others
     */
    public static function sms(string $company, string ...$others): self
    {
        return self::ofTheCore(NotificationChannels::SMS, SmsProvider::class, [$company, ...array_values($others)]);
    }

    /**
     * `Channel::push(FirebasePush::class, ApnsPush::class)`: each device says which one is its own.
     *
     * @param class-string<PushProvider> $company
     * @param class-string<PushProvider> ...$others
     */
    public static function push(string $company, string ...$others): self
    {
        return self::ofTheCore(NotificationChannels::PUSH, PushProvider::class, [$company, ...array_values($others)]);
    }

    /**
     * @param class-string $contract
     * @param non-empty-list<string> $companies
     */
    private static function ofTheCore(string $method, string $contract, array $companies): self
    {
        foreach ($companies as $company) {
            if (!is_subclass_of($company, $contract)) {
                throw new LogicException("{$company} does not implement {$contract} (B31).");
            }
        }

        return self::declare($method, $companies);
    }

    /**
     * Another channel: `Channel::add('toWhatsapp', MetaWhatsapp::class)`. This class has a method `send`, that receives
     * what the method `toWhatsapp` of a notification gives.
     *
     * @param class-string $company
     * @param class-string ...$others
     */
    public static function add(string $method, string $company, string ...$others): self
    {
        if (!NotificationChannels::isAName($method) || NotificationChannels::isOfTheCore($method)) {
            throw new LogicException(
                "{$method}: Channel::add() names a new method of the notifications, such as toWhatsapp (B27).",
            );
        }

        return self::declare($method, [$company, ...array_values($others)]);
    }

    /** @param non-empty-list<class-string> $companies */
    private static function declare(string $method, array $companies): self
    {
        $channel = new self($method, $companies);
        DeclaredChannels::opened()->add($channel);

        return $channel;
    }

    /** Always the first company. The next ones are there for when it does not work. */
    public function failover(): self
    {
        return $this->sharedBy($this->balancing->failover());
    }

    /** Not the same quantity for each company: `->weights(70, 30)`. */
    public function weights(int ...$weights): self
    {
        return $this->sharedBy($this->balancing->weights(array_values($weights)));
    }

    /** The same person always has the same company, as long as it works. */
    public function sticky(): self
    {
        return $this->sharedBy($this->balancing->sticky());
    }

    /** Only the phone numbers that begin so: `->forPrefix('+225', '+226')`. The first line that fits is used. */
    public function forPrefix(string $prefix, string ...$others): self
    {
        $prefixes = [$prefix, ...array_values($others)];

        if ($this->method !== NotificationChannels::SMS || preg_grep(self::PREFIX, $prefixes) !== $prefixes) {
            throw new LogicException(
                "forPrefix() is for the SMS, and takes the beginning of phone numbers, such as '+225' (B38).",
            );
        }

        $this->prefixes = $prefixes;
        $this->balancing = $this->balancing->apartFor(implode(' ', $prefixes));

        return $this;
    }

    private function sharedBy(LoadBalancing $balancing): self
    {
        if ($this->method === NotificationChannels::PUSH) {
            throw new LogicException(
                'Channel::push() only names the companies: each device says which one is its own (B32).',
            );
        }

        $this->balancing = $balancing;

        return $this;
    }

    /** @internal */
    public function isForEverybody(): bool
    {
        return $this->prefixes === [];
    }

    /** @internal */
    public function hasPrefixOf(string $to): bool
    {
        return array_any($this->prefixes, static fn(string $prefix): bool => str_starts_with($to, $prefix));
    }
}
