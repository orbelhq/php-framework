<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Http\Webhooks\SendingKeys;
use Orbel\Http\Webhooks\SendWebhook;
use Orbel\Http\Webhooks\SendWebhookInput;
use Orbel\Http\Webhooks\Webhooks;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Jobs\Events\EventReader;
use Orbel\Persistence\Row;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WebhooksTest extends TestCase
{
    private const string KEY = 'the-key-of-the-webhooks-of-a-shop';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsOneJobForEachTarget(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::send($base, [new WebhookTarget('t1', 'https://a.example.com', 3), self::target('t2')]);

        $jobs = self::jobs($base);
        self::assertSame(['t1', 't2'], array_column($jobs, 'targetId'));
        self::assertSame(['https://a.example.com', 'https://shop.example.com/t2'], array_column($jobs, 'url'));
        self::assertSame([3, 1], array_column($jobs, 'secretNumber'));
        self::assertNotSame($jobs[0]->webhookId ?? '', $jobs[1]->webhookId ?? '');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWritesTheBodyOfTheStandard(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::send($base, [self::target('t1')], ['orderId' => 'o1', 'note' => 'Zoé / "café"']);

        self::assertMatchesRegularExpression(
            '~\A{"type":"order.shipped","timestamp":"\d{4}-\d\d-\d\dT[\d:.]+Z",'
                . '"data":{"orderId":"o1","note":"Zoé / \\\\"café\\\\""}}\z~',
            self::bodies($base)[0] ?? '',
        );
    }

    public function testWritesDataWithoutAnyField(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        self::send($base, [self::target('t1')], []);

        self::assertStringEndsWith('"data":{}}', self::bodies($base)[0] ?? '');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReachesManyTargets(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $ids = array_map(static fn(int $number): string => sprintf('t%04d', $number), range(1, 1_001));

        self::send($base, array_map(self::target(...), $ids));

        self::assertSame($ids, array_column(self::jobs($base), 'targetId'));
    }

    public function testKeepsNothingWithoutATarget(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        self::send($base, []);

        self::assertSame([], self::jobs($base));
    }

    public function testKeepsNothingWhenTheActionIsRefused(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        try {
            $base->transaction->run(static function () use ($base): never {
                self::webhooks($base)->send([self::target('t1')], 'order.shipped', []);

                throw new RuntimeException('refused');
            });
        } catch (RuntimeException $refusal) {
            self::assertSame('refused', $refusal->getMessage());
        }

        self::assertSame([], self::jobs($base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSends64Kilobytes(string $server): void
    {
        $base = TestDatabase::withCrates($server);

        self::send($base, [self::target('t1')], self::dataOfABodyOf(65_536));

        self::assertSame(65_536, strlen(self::bodies($base)[0] ?? ''));
    }

    public function testRefusesOneByteMore(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The webhook order.shipped holds more than 64 KB.');

        self::send($base, [self::target('t1')], self::dataOfABodyOf(65_537));
    }

    public function testShowsTheSecretOfATarget(): void
    {
        $target = self::target('t1');

        self::assertSame(
            SendingKeys::of(self::KEY)->secretFor($target),
            self::webhooks(TestDatabase::unreachable())->secretFor($target),
        );
    }

    /** @return array<string, string> */
    private static function dataOfABodyOf(int $bytes): array
    {
        $empty = '{"type":"order.shipped","timestamp":"2026-12-30T03:00:00.000Z","data":{"text":""}}';

        return ['text' => str_repeat('a', $bytes - strlen($empty))];
    }

    /**
     * @param list<WebhookTarget> $targets
     * @param array<string, mixed> $data
     */
    private static function send(TestDatabase $base, array $targets, array $data = ['orderId' => 'o1']): void
    {
        $base->transaction->run(static fn() => self::webhooks($base)->send($targets, 'order.shipped', $data));
    }

    private static function webhooks(TestDatabase $base): Webhooks
    {
        return new Webhooks($base->transaction, SendingKeys::of(self::KEY));
    }

    private static function target(string $id): WebhookTarget
    {
        return new WebhookTarget($id, "https://shop.example.com/{$id}");
    }

    /** @return list<string> */
    private static function bodies(TestDatabase $base): array
    {
        return array_map(static fn(SendWebhookInput $input): string => $input->body, self::jobs($base));
    }

    /** @return list<SendWebhookInput> by target */
    private static function jobs(TestDatabase $base): array
    {
        $rows = $base->reads()->rows(
            "SELECT payload FROM background_jobs WHERE action = 'SendWebhook' AND event = 'webhook'",
        );
        $inputs = array_map(static fn(Row $row): SendWebhookInput => self::input($row->text('payload')), $rows);
        usort($inputs, static fn(SendWebhookInput $one, SendWebhookInput $other): int
            => $one->targetId <=> $other->targetId);

        return $inputs;
    }

    private static function input(string $payload): SendWebhookInput
    {
        $read = EventReader::of(ActionMethod::of(SendWebhook::class, 'run'))->read($payload);

        return ($read[0] ?? null) instanceof SendWebhookInput ? $read[0] : self::fail('It is not readable.');
    }
}
