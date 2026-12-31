<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Application\CopyOrder;
use Bookshop\Orders\Application\OrderView;
use Bookshop\Orders\Application\PlaceOrder;
use LogicException;
use Orbel\Http\Client\Http;
use Orbel\Jobs\Execution\JobTimedOut;
use Orbel\Testing\RunningProject;
use Orbel\Testing\TestComposition;
use Orbel\Tests\Observability\Reader;
use Override;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class DueJobsTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Http::stopFaking();
    }

    #[DoesNotPerformAssertions]
    public function testDoesAThousandJobsThatFollowEachOther(): void
    {
        self::projectWithCopies('1000')->runJobs();
    }

    public function testShowsTheJobsThatMayNeverEnd(): void
    {
        $project = self::projectWithCopies('1001');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('More than 1000 jobs follow each other, so they may never end. The last ones: '
            . 'CopyOrder > CopyOrder > CopyOrder > CopyOrder > CopyOrder > CopyOrder (F23).');

        $project->runJobs();
    }

    public function testStopsAJobThatLastsTooLong(): void
    {
        $project = new RunningProject(new TestComposition(__DIR__ . '/Bookshop', []));
        self::place($project, 'Endless');
        Reader::ofTheLogs();

        $this->expectException(JobTimedOut::class);

        $project->runJobs();
    }

    private static function projectWithCopies(string $copies): RunningProject
    {
        $project = new RunningProject(new TestComposition(__DIR__ . '/Bookshop', []));
        $id = self::place($project, 'Emma');
        $project->runJobs();
        $project->run(CopyOrder::class, ['orderId' => $id, 'copiesLeft' => $copies]);

        return $project;
    }

    private static function place(RunningProject $project, string $title): string
    {
        Http::fake();
        $placed = $project->run(PlaceOrder::class, ['title' => $title]);

        return $placed instanceof OrderView ? $placed->id->value : '';
    }
}
