<?php

declare(strict_types=1);

namespace App\Tests\Receipts\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Http\Client\Http;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class ReceiptJobsTest extends TestCase
{
    private const array BOOK = ['name' => 'Book', 'price' => ['amount' => 12_00, 'currency' => 'EUR']];

    private TestProject $api;

    private string $tom;

    private string $order;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        Http::fake();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
        $this->order = $this->placeAnOrder()->body['id'];
    }

    public function testAReceiptIsSentAfterEachOrder(): void
    {
        $this->api->runJobs();

        self::assertSame("{\"receiptId\":\"{$this->order}\"}", Http::sent()[0]->body);
    }

    public function testAServiceThatIsStoppedDoesNotBlockTheOrder(): void
    {
        Http::fake(503);

        self::assertSame(201, $this->placeAnOrder()->status);
    }

    public function testAReceiptIsArchivedAfterOneYear(): void
    {
        $this->api->runJobs();
        $this->api->advanceClock('360 days');
        $this->api->runJobs();
        self::assertNull($this->receipt()['archivedAt']);

        $this->api->advanceClock('10 days');
        $this->api->runJobs();
        self::assertNotNull($this->receipt()['archivedAt']);
    }

    public function testOnlyTheTeamSeesAReceipt(): void
    {
        $this->api->runJobs();

        self::assertSame(403, $this->api->as('ann')->get("/v1/receipts/{$this->order}")->status);
        self::assertSame($this->order, $this->receipt()['id']);
    }

    private function placeAnOrder(): TestAnswer
    {
        $book = $this->api->as($this->tom)->post('/v1/products', self::BOOK)->body['id'];

        return $this->api->as('ann')->post('/v1/orders', ['lines' => [['productId' => $book, 'quantity' => 1]]]);
    }

    /** @return array<mixed> */
    private function receipt(): array
    {
        return $this->api->as($this->tom)->get("/v1/receipts/{$this->order}")->body;
    }
}
