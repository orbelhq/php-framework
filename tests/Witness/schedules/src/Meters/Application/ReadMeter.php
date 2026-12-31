<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use DateTimeImmutable;
use Energy\Meters\Domain\MeterState;
use Energy\Meters\Domain\Reading;
use Energy\Meters\Domain\ReadingId;
use Energy\Meters\Domain\ReadingRepository;
use Orbel\Application\Caller;
use Orbel\Observability\Log;
use RuntimeException;

final readonly class ReadMeter
{
    private const int SLOW_SECONDS = 90;

    public function __construct(private MeterQueries $meters, private ReadingRepository $readings) {}

    public function run(Caller $caller, DateTimeImmutable $scheduledFor): void
    {
        match ($this->meters->mainState($caller)) {
            MeterState::Ready => null,
            MeterState::Slow => self::wait(self::SLOW_SECONDS),
            MeterState::Broken => self::breakDown(),
        };

        $this->readings->save(Reading::take(ReadingId::new(), 'main', $scheduledFor, $caller->id));
    }

    private static function wait(int $seconds): void
    {
        Log::info('meter.busy', 'The meter answers slowly');

        // A signal ends a pause.
        while ($seconds > 0) {
            $seconds = sleep($seconds);
        }
    }

    private static function breakDown(): never
    {
        Log::error('meter.broken', 'The meter is broken');

        throw new RuntimeException('The meter is broken.');
    }
}
