<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ProjectNotificationsTest extends TestCase
{
    private const string NEWSROOM = 'newsroom';

    /** It knows the devices of its readers. */
    private const string RADIO = 'radio';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsAPushToTheRegisteredDevice(string $server): void
    {
        $logs = Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite(self::NEWSROOM, $database, self::settings());
        $session = $site->call('POST /v1/sessions', '{"name":"ada"}')->content;
        $token = (string) preg_replace('/.*"token":"([^"]+)".*/', '$1', $session);

        $registered = $site->call('POST /v1/devices', '{"deviceId":"phone"}', ['authorization' => "Bearer {$token}"]);

        self::assertSame(204, $registered->status);
        self::assertContains('notification.sent', self::eventsOfThePush($site, $database, $logs));
    }

    public function testRegistersNoDeviceWithoutASession(): void
    {
        $site = new WitnessSite(self::NEWSROOM, TestDatabase::empty('sqlite:'), self::settings());

        self::assertSame(401, $site->call('POST /v1/devices', '{"deviceId":"phone"}')->status);
    }

    public function testSendsAPushToTheDevicesOfTheProject(): void
    {
        $logs = Reader::ofTheLogs();
        $database = TestDatabase::empty('sqlite:');
        $site = new WitnessSite(self::RADIO, $database, self::settings());

        self::assertContains('notification.sent', self::eventsOfThePush($site, $database, $logs));
    }

    public function testOpensNoAddressWhenTheProjectKeepsTheDevices(): void
    {
        $site = new WitnessSite(self::RADIO, TestDatabase::empty('sqlite:'), self::settings());

        self::assertSame(404, $site->call('POST /v1/devices', '{"deviceId":"phone"}')->status);
    }

    /** @return array<string, string> */
    private static function settings(): array
    {
        return [
            'ECHO_PUSH_URL' => Service::url(),
            'ALLOWED_PRIVATE_HOSTS' => Service::address(),
            'METRICS_WORKER_PORT' => substr(Service::closed(), 10),
        ];
    }

    /** @return array<mixed> the names of the lines that the worker writes */
    private static function eventsOfThePush(WitnessSite $site, TestDatabase $database, Reader $logs): array
    {
        $site->call('POST /v1/readers/ada/news');
        $database->readSide->close();
        $stop = Children::stopWhenEmpty($database, 'SELECT id FROM background_jobs LIMIT 1');

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        return array_column($logs->lines(), 'event.name');
    }
}
