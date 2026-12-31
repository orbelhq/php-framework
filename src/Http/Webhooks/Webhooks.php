<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use LogicException;
use Orbel\Application\Json;
use Orbel\Domain\Uuid7;
use Orbel\Jobs\Queue\JobQueue;
use Orbel\Persistence\Transaction\Transaction;

/** Tells other programs what happened, in the format of https://www.standardwebhooks.com. */
final readonly class Webhooks
{
    /** @internal */
    public const int MAX_BYTES = 64 << 10;

    /** @internal */
    public function __construct(private Transaction $transaction, private SendingKeys $keys) {}

    /**
     * Each target receives it soon after the action, and never when the action is refused.
     *
     * @param list<WebhookTarget> $targets
     * @param array<string, mixed> $data what you want to make public
     */
    public function send(array $targets, string $type, array $data): void
    {
        $body = $this->body($type, $data);
        $job = SendingJob::declared();
        $payloads = array_map(static fn(WebhookTarget $target): array => [
            'webhookId' => Uuid7::next(),
            'targetId' => $target->id,
            'url' => $target->url,
            'secretNumber' => $target->secretNumber,
            'body' => $body,
        ], $targets);

        new JobQueue($this->transaction)->add($job, $job->event, $payloads);
    }

    /** @param array<string, mixed> $data */
    private function body(string $type, array $data): string
    {
        $now = $this->transaction->currentTime();
        $body = Json::write((object) ['type' => $type, 'timestamp' => $now, 'data' => (object) $data]);

        return strlen($body) <= self::MAX_BYTES ? $body : throw new LogicException(
            "The webhook {$type} holds more than 64 KB. Give it identifiers: its target reads the rest (B18).",
        );
    }

    /** `whsec_…`, that the target needs to check what it receives. Show it to nobody else. */
    public function secretFor(WebhookTarget $target): string
    {
        return $this->keys->secretFor($target);
    }
}
