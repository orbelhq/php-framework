<?php

declare(strict_types=1);

namespace App\Tests\Users\EntryPoints;

use App\Users\Application\CreateUser;
use App\Users\Application\SuspendUser;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class UserRoutesTest extends TestCase
{
    private TestProject $api;

    private string $tom;

    private string $ann;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
        $this->ann = $this->api->run(CreateUser::class, email: 'ann@example.com', role: 'team')->id->value;
    }

    public function testOnlyTheTeamSuspendsAUser(): void
    {
        $address = "/v1/users/{$this->ann}/suspend";

        self::assertSame(403, $this->api->as('ben')->post($address)->status);
        self::assertSame(204, $this->api->as($this->tom)->post($address)->status);
    }

    public function testASuspendedMemberOfTheTeamLosesTheirRights(): void
    {
        $this->api->run(SuspendUser::class, userId: $this->ann);

        self::assertSame(403, $this->api->as($this->ann)->post("/v1/users/{$this->tom}/suspend")->status);
    }

    public function testASuspendedUserHasNoSessionAnyMore(): void
    {
        $badge = $this->api->as($this->tom)->post('/v1/badges', ['userId' => $this->ann])->body['code'];
        $this->api->post('/v1/badge-sessions', ['badge' => $badge]);
        self::assertCount(1, $this->api->as($this->ann)->get('/v1/sessions')->body['items']);

        $this->api->run(SuspendUser::class, userId: $this->ann);

        self::assertSame([], $this->api->as($this->ann)->get('/v1/sessions')->body['items']);
    }
}
