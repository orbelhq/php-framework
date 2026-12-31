<?php

declare(strict_types=1);

namespace App\Tests\Products\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class ProductRoutesTest extends TestCase
{
    private const array TEA = ['name' => 'Tea', 'price' => ['amount' => 5_00, 'currency' => 'EUR']];

    private TestProject $api;

    private string $tom;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
    }

    public function testEverybodySeesAProduct(): void
    {
        self::assertSame('Tea', $this->api->get("/v1/products/{$this->tea()}")->body['name']);
    }

    public function testOnlyTheTeamAddsAProduct(): void
    {
        self::assertSame(403, $this->api->as('ann')->post('/v1/products', self::TEA)->status);
        self::assertSame(201, $this->api->as($this->tom)->post('/v1/products', self::TEA)->status);
    }

    public function testOnlyTheTeamCorrectsAProduct(): void
    {
        $address = "/v1/products/{$this->tea()}";
        $this->api->get($address);

        self::assertSame(403, $this->api->as('ann')->patch($address, ['name' => 'Coffee'])->status);
        self::assertSame('Coffee', $this->api->as($this->tom)->patch($address, ['name' => 'Coffee'])->body['name']);
    }

    public function testAProductHasANameOf200CharactersAtMost(): void
    {
        $team = $this->api->as($this->tom);

        self::assertSame(201, $team->post('/v1/products', ['name' => str_repeat('a', 200)] + self::TEA)->status);
        self::assertSame(422, $team->post('/v1/products', ['name' => str_repeat('a', 201)] + self::TEA)->status);
    }

    public function testACorrectedNameHas200CharactersAtMost(): void
    {
        $address = "/v1/products/{$this->tea()}";
        $team = $this->api->as($this->tom);
        $this->api->get($address);

        self::assertSame(422, $team->patch($address, ['name' => str_repeat('a', 201)])->status);
        self::assertSame(200, $team->patch($address, ['name' => str_repeat('a', 200)])->status);
    }

    public function testOnlyTheTeamWithdrawsAProduct(): void
    {
        $address = "/v1/products/{$this->tea()}/withdraw";

        self::assertSame(403, $this->api->as('ann')->post($address)->status);
        self::assertFalse($this->api->as($this->tom)->post($address)->body['isForSale']);
    }

    private function tea(): string
    {
        return $this->api->as($this->tom)->post('/v1/products', self::TEA)->body['id'];
    }
}
