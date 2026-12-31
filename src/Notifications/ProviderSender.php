<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use Closure;
use Orbel\Application\ActionMethod;
use Orbel\Http\Client\RoundRobin;
use Orbel\Observability\Log;
use Override;

/**
 * Gives a message to one of the companies that carry its channel.
 *
 * @internal
 */
final readonly class ProviderSender implements Sender
{
    /** @var non-empty-list<object> the ones of all the lines: an earlier try perhaps followed another line */
    private array $companies;

    /**
     * @param non-empty-list<Channel> $lines the ones of the same channel
     * @param Closure(class-string): object $build gives a company, the same one each time
     */
    public function __construct(private array $lines, Closure $build)
    {
        // A company without its setting stops the start, not the first message (B2).
        $this->companies = array_map($build, self::classes($lines));
    }

    #[Override]
    public function send(Message $message, string $to): void
    {
        $line = array_find($this->lines, static fn(Channel $line): bool => $line->hasPrefixOf($to))
            ?? array_last($this->lines);
        RoundRobin::balanced($this->companies, $line->balancing, $to)->call(
            static fn(object $company): mixed => ActionMethod::of($company::class, 'send')->on($company)($message),
        );
        Log::info('notification.sent', 'A message left');
    }

    /**
     * @param non-empty-list<Channel> $lines
     * @return non-empty-list<class-string>
     */
    private static function classes(array $lines): array
    {
        return array_values(array_unique(array_merge(...array_column($lines, 'companies'))));
    }
}
