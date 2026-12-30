<?php

declare(strict_types=1);

namespace Orbel\Tests\Discovery;

use LogicException;
use Orbel\Config\CoreSettings;
use Orbel\Discovery\ProjectExports;
use Orbel\Observability\Metrics;
use Orbel\Tests\Http\Client\Service;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

final class ProjectExportsTest extends TestCase
{
    public function testRefusesAPrivateAddressThatNobodyAllowed(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ALLOWED_PRIVATE_HOSTS');

        self::with(['SENTRY_DSN' => 'https://k1@10.0.0.7/42'])->refusePrivateAddress();
    }

    #[DoesNotPerformAssertions]
    public function testStartsBeforeItsServiceHasAMachine(): void
    {
        self::with(['SENTRY_DSN' => 'https://k1@nowhere.invalid/42'])->refusePrivateAddress();
    }

    public function testSendsToAnAllowedAddress(): void
    {
        $host = Service::address();
        apcu_clear_cache();
        $name = bin2hex(random_bytes(8));
        $given = ['SENTRY_DSN' => "http://k1@{$host}/answers/{$name}/200/42", 'ALLOWED_PRIVATE_HOSTS' => $host];
        new CoreSettings($given)->observation->failures()?->keep('{"a":1}');
        self::with($given)->sender->send();

        self::assertSame('x', file_get_contents(sys_get_temp_dir() . "/orbel-calls-{$name}"));
    }

    /** @param array<string, string> $given */
    private static function with(array $given): ProjectExports
    {
        return new ProjectExports(new CoreSettings($given), Metrics::ofTheProgram());
    }
}
