<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Http\Client\ExportSender;
use Orbel\Http\Client\FakeClient;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Jobs\Worker\ExportProcess;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Observability\Reports;
use PHPUnit\Framework\TestCase;

final class ExportProcessTest extends TestCase
{
    public function testSendsInAnotherProcess(): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(200));
        $process = new ExportProcess(new ExportSender([$export], new HttpRequest($service)));
        $export->keep('{"a":1}');

        $process->look(Children::workThenDie(...));
        $process->sendTheRest();

        self::assertSame([], $service->sent);
    }

    public function testStartsOneProcessAtATime(): void
    {
        $export = Reports::ofNothingYet()->export;
        $process = new ExportProcess(new ExportSender([$export], new HttpRequest(
            new FakeClient(new HttpResponse(200)),
        )));
        $export->keep('{"a":1}');
        $slowly = static function (Closure $send): void {
            apcu_inc('senders');
            usleep(300_000);
            Children::workThenDie($send);
        };

        $process->look($slowly);
        $process->look($slowly);
        $process->sendTheRest();

        self::assertSame(1, apcu_fetch('senders'));
    }

    public function testWaitsForTheOtherProcessAtTheEnd(): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(200));
        $process = new ExportProcess(new ExportSender([$export], new HttpRequest($service)));
        $export->keep('{"a":1}');

        $process->look(static function (): void {
            usleep(200_000);
            apcu_store('ended', true);
            Children::workThenDie(static function (): void {});
        });
        $process->sendTheRest();

        self::assertTrue(apcu_fetch('ended'));
        self::assertCount(1, $service->sent);
    }

    public function testLeavesNoProcessBehindASilentService(): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(200));
        $process = new ExportProcess(new ExportSender([$export], new HttpRequest($service)));
        $export->keep('{"a":1}');

        $process->look(static function (): void {
            apcu_store('child', posix_getpid());
            Children::workThenDie(static fn(): int => sleep(20));
        });
        $process->sendTheRest();

        self::assertSame([], $service->sent);
        $child = apcu_fetch('child');
        pcntl_waitpid(is_int($child) ? $child : 0, $status);
        self::assertTrue(is_int($status) && pcntl_wifsignaled($status));
    }

    public function testSendsTheRestInItsOwnProcess(): void
    {
        $export = Reports::ofNothingYet()->export;
        $service = new FakeClient(new HttpResponse(200));
        $export->keep('{"a":1}');

        new ExportProcess(new ExportSender([$export], new HttpRequest($service)))->sendTheRest();

        self::assertCount(1, $service->sent);
    }
}
