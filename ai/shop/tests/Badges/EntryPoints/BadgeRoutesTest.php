<?php

declare(strict_types=1);

namespace App\Tests\Badges\EntryPoints;

use App\Users\Application\CreateUser;
use App\Users\Application\SuspendUser;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class BadgeRoutesTest extends TestCase
{
    private TestProject $api;

    private string $tom;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
    }

    public function testOnlyTheTeamGivesABadge(): void
    {
        self::assertSame(403, $this->api->as('ann')->post('/v1/badges', ['userId' => 'ann'])->status);
        self::assertSame(201, $this->api->as($this->tom)->post('/v1/badges', ['userId' => 'ann'])->status);
    }

    public function testEverybodySignsInWithTheirBadge(): void
    {
        self::assertSame(201, $this->signIn($this->badge())->status);
        self::assertSame(401, $this->signIn('false')->status);
    }

    public function testASuspendedUserNoLongerSignsIn(): void
    {
        $badge = $this->badge();
        $this->api->run(SuspendUser::class, userId: $this->tom);
        $this->api->advanceClock('1 hour');

        self::assertSame(401, $this->signIn($badge)->status);
    }

    public function testABadgeHas100CharactersAtMost(): void
    {
        self::assertSame(401, $this->signIn(str_repeat('a', 100))->status);
        self::assertSame(422, $this->signIn(str_repeat('a', 101))->status);
    }

    public function testADeviceHasANameOf100CharactersAtMost(): void
    {
        $badge = $this->badge();

        self::assertSame(201, $this->signIn($badge, str_repeat('a', 100))->status);
        self::assertSame(422, $this->signIn($badge, str_repeat('a', 101))->status);
    }

    private function badge(): string
    {
        return $this->api->as($this->tom)->post('/v1/badges', ['userId' => $this->tom])->body['code'];
    }

    private function signIn(string $badge, string $device = ''): TestAnswer
    {
        return $this->api->post('/v1/badge-sessions', ['badge' => $badge, 'deviceName' => $device]);
    }
}
