<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use APCUIterator;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Worker\WorkerGroup;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\TestCase;

final class ProjectServersTest extends TestCase
{
    public function testKeepsNoConnectionAfterALookAtTheWorker(): void
    {
        $base = TestDatabase::empty('sqlite:');
        new WitnessSite('jobs', $base);
        apcu_clear_cache();
        $settings = new CoreSettings(['DATABASE_URL' => $base->address, 'TRUSTED_PROXIES' => 'none']);
        $root = new CompositionRoot($settings, new ProjectFolder(__DIR__ . '/../Witness/jobs'));
        $group = new WorkerGroup('', 1, new WorkerSignals(), static function (): void {});

        $answer = $root->servers->healthOfTheWorker()->answer('/health/ready', $group);

        self::assertSame(204, $answer->status);
        self::assertSame(0, new APCUIterator('/orbel:connection:/')->getTotalCount());
    }
}
