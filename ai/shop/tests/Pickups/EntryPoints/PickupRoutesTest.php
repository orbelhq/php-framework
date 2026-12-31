<?php

declare(strict_types=1);

namespace App\Tests\Pickups\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class PickupRoutesTest extends TestCase
{
    private TestProject $api;

    private string $tom;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
    }

    public function testALockerHasANameOf10CharactersAtMost(): void
    {
        self::assertSame(201, $this->prepare($this->tom, str_repeat('A', 10))->status);
        self::assertSame(422, $this->prepare($this->tom, str_repeat('A', 11))->status);
    }

    public function testOnlyTheTeamPreparesAPickup(): void
    {
        self::assertSame(403, $this->prepare('ann', 'A1')->status);
        self::assertSame(201, $this->prepare($this->tom, 'A1')->status);
    }

    public function testOnlyTheTeamCollectsAPickup(): void
    {
        $pickup = $this->prepare($this->tom, 'A1')->body['id'];

        self::assertSame(403, $this->api->as('ann')->post("/v1/pickups/{$pickup}/collect")->status);
        self::assertSame(200, $this->api->as($this->tom)->post("/v1/pickups/{$pickup}/collect")->status);
    }

    public function testLockerAlreadyTakenAccepts(): void
    {
        $pickup = $this->prepare($this->tom, 'A1')->body['id'];
        $this->api->as($this->tom)->post("/v1/pickups/{$pickup}/collect");

        self::assertSame(201, $this->prepare($this->tom, 'A1')->status);
    }

    public function testLockerAlreadyTakenRejects(): void
    {
        $this->prepare($this->tom, 'A1');

        self::assertSame('locker_already_taken', $this->prepare($this->tom, 'A1')->code);
    }

    private function prepare(string $user, string $locker): TestAnswer
    {
        $pickup = ['orderId' => 'order-1', 'locker' => $locker, 'phone' => '+33612345678'];

        return $this->api->as($user)->post('/v1/pickups', $pickup);
    }
}
