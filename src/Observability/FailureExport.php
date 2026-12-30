<?php

declare(strict_types=1);

namespace Orbel\Observability;

/**
 * The failures that wait for a service that reads the envelopes of Sentry (O23):
 * https://develop.sentry.dev/sdk/foundations/envelopes/
 *
 * @internal
 */
final readonly class FailureExport
{
    private const string TYPE = 'application/x-sentry-envelope';

    private SendingQueue $waiting;

    public function __construct(public SentryAddress $address)
    {
        $this->waiting = new SendingQueue('failures');
    }

    /** @param string $report in JSON */
    public function keep(string $report): void
    {
        $this->waiting->add($report);
    }

    public function isEmpty(): bool
    {
        return $this->waiting->isEmpty();
    }

    public function next(): ?ExportMessage
    {
        $report = $this->waiting->take();

        return $report === null ? null : new ExportMessage(
            $this->address->url,
            $this->address->headers(),
            self::TYPE,
            self::envelope($report),
        );
    }

    /** @param string $errorType the status that the service answered, or the class of the error */
    public function logLoss(string $errorType): void
    {
        Log::warn('sentry.failed', 'SENTRY_DSN did not receive a failure', ['error.type' => $errorType]);
    }

    /** Sentry compares the time of this message with its own clock. */
    private static function envelope(string $report): string
    {
        $id = bin2hex(random_bytes(16));
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $size = strlen($report);

        return <<<TEXT
            {"event_id":"{$id}","sent_at":"{$now}"}
            {"type":"event","length":{$size}}
            {$report}

            TEXT;
    }
}
