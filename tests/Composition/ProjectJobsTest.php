<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition;

use InvalidArgumentException;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Http\Client\Service;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ProjectJobsTest extends TestCase
{
    /** Of the services that call this project. */
    private const array SECRETS = [
        'CARD_WEBHOOK_SECRET' => 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
        'WALLET_WEBHOOK_SECRET' => 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
        'BANK_WEBHOOK_SECRET' => 'the-secret-of-the-webhooks-of-a-bank',
    ];

    #[Override]
    protected function tearDown(): void
    {
        Children::leaveTheSignals();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesATaskForEachItemWhenItsTimeComes(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite('schedules', $database, ['METRICS_WORKER_PORT' => substr(Service::closed(), 10)]);
        array_map(static fn() => $site->call('POST /v1/invoices', '{}'), range(1, 3));
        $isDue = "INSERT INTO scheduled_tasks VALUES ('RemindInvoice', '1 minute', '2026-12-30 03:00:00')";
        $database->transaction->run(static fn() => $database->transaction->execute($isDue));
        $database->readSide->close();
        $stop = Children::stopWhenEmpty($database, 'SELECT id FROM invoices WHERE reminder_count = 0 LIMIT 1');

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $counts = $database->connection->rows(Statement::of('SELECT reminder_count FROM invoices', []));
        self::assertSame([1, 1, 1], array_map(static fn(Row $row): int => $row->integer('reminder_count'), $counts));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsAWebhookAndHearsThatItsTargetIsGone(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite('webhooks', $database, [
            ...self::SECRETS,
            'WEBHOOK_SENDING_KEY' => 'the-key-of-the-webhooks-of-a-shop',
            'ALLOWED_PRIVATE_HOSTS' => Service::address(),
            'METRICS_WORKER_PORT' => substr(Service::closed(), 10),
        ]);
        $site->call('POST /v1/subscribers', '{"url":"' . Service::url('/status/410') . '"}');
        $site->call('POST /v1/announcements', '{"text":"Hello"}');
        $database->readSide->close();
        $stop = Children::stopWhenEmpty($database, 'SELECT id FROM subscribers WHERE is_active LIMIT 1');

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $left = $database->connection->rows(Statement::of('SELECT id FROM subscribers WHERE is_active', []));
        self::assertSame([], $left);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesEachCompanyItsTurnToSendTheNotifications(string $server): void
    {
        Reader::ofTheLogs();
        $database = TestDatabase::empty($server);
        $site = new WitnessSite('notifications', $database, [
            ...self::companies(),
            'METRICS_WORKER_PORT' => substr(Service::closed(), 10),
        ]);
        array_map(static fn(int $person) => self::ship($site, "+2280{$person}"), [1, 2, 3, 4]);
        $database->readSide->close();
        $stop = Children::stopWhenEmpty($database, 'SELECT id FROM background_jobs LIMIT 1');

        $site->command('worker');
        pcntl_waitpid($stop, $status);

        $turns = $database->connection->rows(Statement::of(
            "SELECT total FROM rate_limits WHERE name LIKE 'turn %' ORDER BY total",
            [],
        ));
        self::assertSame([4], array_map(static fn(Row $row): int => $row->integer('total'), $turns));
    }

    public function testNeedsNoCompanyOnTheMachineOfADeveloper(): void
    {
        $site = new WitnessSite('faults/no-sms-company', TestDatabase::empty('sqlite:'), ['ENVIRONMENT' => 'local']);

        self::assertSame(404, $site->call('GET /v1/flowers')->status);
    }

    public function testGivesTheEmailsToTheMailServerOfTheProject(): void
    {
        $site = new WitnessSite('emails', TestDatabase::empty('sqlite:'), [
            'EMAIL_URL' => 'smtps://mail.example.com',
            'EMAIL_FROM' => 'The Banquet <banquet@example.com>',
        ]);

        self::assertSame(404, $site->call('GET /v1/letters')->status);
    }

    /** @return array<string, string> the address of each company that the witness `notifications` calls */
    private static function companies(): array
    {
        $names = ['ALPHA_SMS_URL', 'BETA_SMS_URL', 'DELTA_SMS_URL', 'GAMMA_SMS_URL', 'META_WHATSAPP_URL'];

        return [...array_fill_keys($names, Service::url()), 'ALLOWED_PRIVATE_HOSTS' => Service::address()];
    }

    private static function ship(WitnessSite $site, string $phone): void
    {
        $answer = $site->call('POST /v1/orders', "{\"phone\":\"{$phone}\"}");
        $id = (string) preg_replace('/.*"id":"([^"]+)".*/', '$1', $answer->content);
        $site->call("POST /v1/orders/{$id}/shipments");
    }

    public function testRefusesToStartWithoutTheKeyOfTheWebhooks(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This project sends webhooks, and WEBHOOK_SENDING_KEY is missing or wrong.');

        new WitnessSite('webhooks', TestDatabase::empty('sqlite:'), self::SECRETS);
    }
}
