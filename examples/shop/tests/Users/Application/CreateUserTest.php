<?php

declare(strict_types=1);

namespace App\Tests\Users\Application;

use App\Users\Application\CreateUser;
use App\Users\Domain\Errors\EmailTaken;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class CreateUserTest extends TestCase
{
    public function testEmailTakenAccepts(): void
    {
        $api = new TestProject();
        $api->run(CreateUser::class, email: 'ann@example.com');

        self::assertNotNull($api->run(CreateUser::class, email: 'ben@example.com'));
    }

    public function testEmailTakenRejects(): void
    {
        $api = new TestProject();
        $api->run(CreateUser::class, email: 'ann@example.com');

        $this->expectException(EmailTaken::class);
        $api->run(CreateUser::class, email: 'Ann@example.com');
    }
}
