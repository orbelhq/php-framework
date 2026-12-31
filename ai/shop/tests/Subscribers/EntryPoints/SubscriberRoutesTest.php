<?php

declare(strict_types=1);

namespace App\Tests\Subscribers\EntryPoints;

use App\Subscribers\Application\NotifySubscribers;
use App\Subscribers\Application\StopSubscriber;
use App\Users\Application\CreateUser;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class SubscriberRoutesTest extends TestCase
{
    private const array BOOK = ['name' => 'Book', 'price' => ['amount' => 12_00, 'currency' => 'EUR']];

    private const string PARTNER = 'https://partner.example.com';

    private TestProject $api;

    private string $tom;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
    }

    public function testOnlyTheTeamAddsASubscriber(): void
    {
        self::assertSame(403, $this->subscribe('ann', self::PARTNER)->status);
        self::assertSame(201, $this->subscribe($this->tom, self::PARTNER)->status);
    }

    public function testASubscriberLearnsEachOrder(): void
    {
        Http::fake();
        $this->subscribe($this->tom, self::PARTNER);
        $this->placeAnOrder();
        self::assertCount(1, $this->received());
    }

    public function testASubscriberThatIsStoppedReceivesNothing(): void
    {
        Http::fake();
        $subscriber = $this->subscribe($this->tom, self::PARTNER)->body['id'];
        $this->api->run(StopSubscriber::class, targetId: $subscriber);
        $this->placeAnOrder();
        self::assertSame([], $this->received());
    }

    public function testASubscriberThatNoLongerExistsIsStopped(): void
    {
        Http::fake(410);
        $this->subscribe($this->tom, self::PARTNER);
        $this->api->run(NotifySubscribers::class, orderId: 'order-1');
        $this->api->runJobs();

        Http::fake();
        $this->api->run(NotifySubscribers::class, orderId: 'order-2');
        $this->api->runJobs();

        self::assertSame([], $this->received());
    }

    private function subscribe(string $user, string $url): TestAnswer
    {
        return $this->api->as($user)->post('/v1/subscribers', ['url' => $url]);
    }

    private function placeAnOrder(): void
    {
        $book = $this->api->as($this->tom)->post('/v1/products', self::BOOK)->body['id'];
        $this->api->as('ann')->post('/v1/orders', ['lines' => [['productId' => $book, 'quantity' => 1]]]);
        $this->api->runJobs();
    }

    /** @return array<HttpRequest> */
    private function received(): array
    {
        return array_filter(Http::sent(), static fn(HttpRequest $sent): bool => $sent->url === self::PARTNER);
    }
}
