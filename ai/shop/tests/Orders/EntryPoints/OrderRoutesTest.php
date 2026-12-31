<?php

declare(strict_types=1);

namespace App\Tests\Orders\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class OrderRoutesTest extends TestCase
{
    private const array BOOK = ['name' => 'Book', 'price' => ['amount' => 12_00, 'currency' => 'EUR']];

    private TestProject $api;

    private string $tom;

    private string $book;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
        $this->book = $this->api->as($this->tom)->post('/v1/products', self::BOOK)->body['id'];
    }

    public function testAnOrderHas100LinesAtMost(): void
    {
        self::assertSame(201, $this->place('ann', 100)->status);
        self::assertSame(422, $this->place('ann', 101)->status);
    }

    public function testThePriceIsTheOneOfTheProduct(): void
    {
        self::assertSame(['amount' => 24_00, 'currency' => 'EUR'], $this->place('ann', 2)->body['total']);
    }

    public function testOnlyTheCustomerSeesAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(404, $this->api->as('ben')->get("/v1/orders/{$order}")->status);
        self::assertSame('placed', $this->api->as('ann')->get("/v1/orders/{$order}")->body['status']);
    }

    public function testOnlyTheCustomerListsTheirOrders(): void
    {
        $this->place('ann');

        self::assertSame([], $this->api->as('ben')->get('/v1/orders')->body['items']);
        self::assertCount(1, $this->api->as('ann')->get('/v1/orders')->body['items']);
    }

    public function testTheLastOrderComesFirst(): void
    {
        $orders = [];

        foreach ([1, 2, 3] as $lines) {
            $orders[] = $this->place('ann', $lines)->body['id'];
            $this->api->advanceClock('1 minute');
        }

        self::assertSame(array_reverse($orders), $this->listed('/v1/orders'));
        self::assertSame($orders, $this->listed('/v1/orders?sort=placedAt'));
    }

    public function testTheListKeepsOnlyTheStatusThatIsAsked(): void
    {
        $order = $this->place('ann')->body['id'];
        $this->place('ann');
        $this->api->as('ann')->post("/v1/orders/{$order}/cancel");

        self::assertSame([$order], $this->listed('/v1/orders?status=cancelled'));
    }

    public function testOnlyTheCustomerCancelsAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(404, $this->api->as('ben')->post("/v1/orders/{$order}/cancel")->status);
        self::assertSame('cancelled', $this->api->as('ann')->post("/v1/orders/{$order}/cancel")->body['status']);
    }

    public function testOnlyTheTeamShipsAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(403, $this->api->as('ann')->post("/v1/orders/{$order}/ship")->status);
        self::assertSame('shipped', $this->api->as($this->tom)->post("/v1/orders/{$order}/ship")->body['status']);
    }

    /** @return list<string> */
    private function listed(string $address): array
    {
        return array_column($this->api->as('ann')->get($address)->body['items'], 'id');
    }

    private function place(string $customer, int $lines = 1): TestAnswer
    {
        $line = ['productId' => $this->book, 'quantity' => 1];

        return $this->api->as($customer)->post('/v1/orders', ['lines' => array_fill(0, $lines, $line)]);
    }
}
