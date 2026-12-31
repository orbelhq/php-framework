<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use Orbel\Observability\Export\Export;
use Orbel\Observability\Export\ExportMessage;

/**
 * Sends what observes the program, away from the threads that answer (O25). What a service refuses is lost.
 *
 * @internal
 */
final readonly class ExportSender
{
    /** For two services, less than the 10 seconds that a thread has after an answer. */
    private const int SECONDS_FOR_A_SERVICE = 4;

    /** Of the time that the system gives before it kills the program (P11). */
    private const int SECONDS_BEFORE_THE_END = 2;

    private const string PAUSE = 'orbel:export-pause:';

    private const string LOGGED = 'orbel:export-loss:';

    private const int SECONDS_BETWEEN_TWO_LOGS = 60;

    /** What Sentry asks for after an answer 429 that gives no time. */
    private const int USUAL_SECONDS_OF_A_PAUSE = 60;

    private const int MOST_SECONDS_OF_A_PAUSE = 3_600;

    /** @param list<Export> $exports none when the project sends nothing */
    public function __construct(private array $exports, private HttpRequest $request) {}

    public function hasWork(): bool
    {
        return array_any($this->exports, static fn(Export $export): bool
            => !$export->isEmpty() && !apcu_exists(self::PAUSE . $export->url));
    }

    public function send(): void
    {
        $this->sendDuring(self::SECONDS_FOR_A_SERVICE);
    }

    /** Each thread does it when it ends, so nobody leaves something behind. */
    public function sendTheRest(): void
    {
        $this->sendDuring(self::SECONDS_BEFORE_THE_END);
    }

    /** @param int $seconds for each service, when it does not answer */
    private function sendDuring(int $seconds): void
    {
        foreach ($this->exports as $export) {
            $this->empty($export, $seconds);
        }
    }

    private function empty(Export $export, int $seconds): void
    {
        $end = hrtime(true) + $seconds * 1_000_000_000;

        while (hrtime(true) < $end && !apcu_exists(self::PAUSE . $export->url)) {
            $message = $export->next();

            if ($message === null || !$this->isSent($export, $message, $end)) {
                return;
            }
        }
    }

    /** @param int $end as `hrtime()` says it */
    private function isSent(Export $export, ExportMessage $message, int $end): bool
    {
        $seconds = max(1, (int) ceil(($end - hrtime(true)) / 1e9));

        try {
            $this->request
                ->withTimeout("{$seconds} seconds")
                ->withHeaders($message->headers)
                ->withBody($message->body, $message->type)
                ->post($message->url);

            return true;
        } catch (ServiceFailed|ServiceUnavailable|LogicException $error) {
            $this->logLoss($export, $error);
            $this->pause($message->url, self::secondsAfter($error));

            return false;
        }
    }

    /** A service that is down for a day does not fill the logs. */
    private function logLoss(Export $export, LogicException|ServiceFailed|ServiceUnavailable $error): void
    {
        if (apcu_add(self::LOGGED . $export->url, true, self::SECONDS_BETWEEN_TWO_LOGS)) {
            $status = $error instanceof LogicException ? null : $error->response?->status;
            $export->logLoss($status === null ? $error::class : (string) $status);
        }
    }

    /** A LogicException says that the name of the service now leads to a private machine. */
    private static function secondsAfter(LogicException|ServiceFailed|ServiceUnavailable $error): int
    {
        if ($error instanceof LogicException) {
            return self::USUAL_SECONDS_OF_A_PAUSE;
        }

        $asked = $error->response?->retryAfter();

        return match (true) {
            $error instanceof ServiceUnavailable && $error->isPaused => $error->retryAfter,
            $error->response?->status === 429 => $asked ?? self::USUAL_SECONDS_OF_A_PAUSE,
            default => $asked ?? 0,
        };
    }

    private function pause(string $url, int $seconds): void
    {
        if ($seconds > 0) {
            apcu_store(self::PAUSE . $url, true, min($seconds, self::MOST_SECONDS_OF_A_PAUSE));
        }
    }
}
