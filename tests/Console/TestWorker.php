<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use Orbel\Config\MemoryLimit;
use Orbel\Console\WorkerCommand;
use Orbel\Http\Client\ExportSender;
use Orbel\Http\Client\FakeClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Jobs\Worker\ExportProcess;
use Orbel\Jobs\Worker\WorkerHealth;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\JobsPage;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\TestDatabase;

final readonly class TestWorker
{
    public static function command(Workshop $workshop, TestDatabase $base, string $files = ''): WorkerCommand
    {
        $ready = static fn(): OutgoingResponse => new OutgoingResponse(204);
        $health = new WorkerHealth(Service::closed(), $ready, static fn(): MetricsPage => JobsPage::of($base));

        return new WorkerCommand(
            $workshop->worker(),
            $health,
            $files === '' ? Workshop::folder() . '/w' : $files,
            1,
            $base->readSide,
            MemoryLimit::of(''),
            new ExportProcess(new ExportSender([], new HttpRequest(new FakeClient(new HttpResponse(200))))),
        );
    }
}
