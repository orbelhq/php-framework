<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Export\FailureExport;
use Orbel\Observability\Export\SentryAddress;
use Orbel\Observability\Log;
use Orbel\Observability\Logging\Logger;

/** What waits for Sentry in the program that runs the tests. */
final readonly class Reports
{
    private function __construct(public FailureExport $export) {}

    public static function ofNothingYet(): self
    {
        apcu_clear_cache();

        return new self(new FailureExport(SentryAddress::of('https://k1@sentry.example.com/42')));
    }

    public static function ofTheLogs(): self
    {
        $reports = self::ofNothingYet();
        Log::start(new Logger(Reader::open()->output(), failures: $reports->export));

        return $reports;
    }

    /** @return list<string> the sentences of the failures */
    public function messages(): array
    {
        $messages = [];

        for ($message = $this->export->next(); $message !== null; $message = $this->export->next()) {
            $report = (array) json_decode(explode("\n", $message->body)[2] ?? '', associative: true);
            $sentence = self::exceptionIn($report)['value'] ?? '';
            $messages[] = is_string($sentence) ? $sentence : '';
        }

        return $messages;
    }

    /**
     * @param array<mixed> $report
     * @return array<mixed>
     */
    public static function exceptionIn(array $report): array
    {
        return array_reduce(
            ['exception', 'values', 0],
            static fn(array $part, int|string $key): array => (array) ($part[$key] ?? []),
            $report,
        );
    }
}
