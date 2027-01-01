<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Observability\Log;
use Orbel\Observability\Logging\Logger;
use Override;
use PHPUnit\Event\Event;
use PHPUnit\Event\Test\AfterLastTestMethodErrored;
use PHPUnit\Event\Test\AfterLastTestMethodFailed;
use PHPUnit\Event\Test\BeforeFirstTestMethodErrored;
use PHPUnit\Event\Test\BeforeFirstTestMethodFailed;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestSuite\Finished as SuiteFinished;
use PHPUnit\Event\Tracer\Tracer;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/** Shows the logs of a test only when it fails. `phpunit.xml` names it. */
final class LogsOnFailure implements Extension, Tracer
{
    private readonly TestLogs $logs;

    private string $failures = '';

    private bool $isInTest = false;

    public function __construct()
    {
        $this->logs = TestLogs::keep();
        Log::start(new Logger(TestLogs::output()));
    }

    #[Override]
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerTracer($this);
    }

    #[Override]
    public function trace(Event $event): void
    {
        match ($event::class) {
            Failed::class, Errored::class,
            BeforeFirstTestMethodFailed::class, BeforeFirstTestMethodErrored::class,
            AfterLastTestMethodFailed::class, AfterLastTestMethodErrored::class => $this->remember($event),
            PreparationStarted::class => $this->startTest(),
            Finished::class, SuiteFinished::class => $this->endTest(),
            ExecutionFinished::class => $this->logs->stop(),
            default => null,
        };
    }

    /** The logs wait for the end of the test, because its tearDown writes some too. */
    private function remember(Event $failure): void
    {
        $this->failures .= "\n{$failure->asString()}";
    }

    /** PHPUnit never says that a test is finished when its setUp stopped it. */
    private function startTest(): void
    {
        if ($this->isInTest) {
            $this->endTest();
        }

        $this->isInTest = true;
    }

    private function endTest(): void
    {
        $lines = $this->logs->text();

        if ($this->failures !== '' && $lines !== '') {
            file_put_contents('php://output', "{$this->failures}\n{$lines}");
        }

        $this->logs->erase();
        $this->failures = '';
        $this->isInTest = false;
    }
}
