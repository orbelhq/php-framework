<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\Role;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RoleTest extends TestCase
{
    #[TestWith(['App\Users\UserService', 'App\Users Service'])]
    #[TestWith(['App\Orders\Domain\OrderService', 'App\Orders Domain'])]
    #[TestWith(['OrbelShop\Users\UserController', 'OrbelShop\Users Controller'])]
    #[TestWith(['Testsuite\Users\UserStatus', 'Testsuite\Users '])]
    #[TestWith(['Orbel\Data\Table', ''])]
    #[TestWith(['Tests\Feature\UsersTest', ''])]
    #[TestWith(['Bootstrap\Middleware\Trace', ''])]
    #[TestWith(['App\Kernel', ''])]
    public function testTheNameOfAClassSaysItsRole(string $class, string $expected): void
    {
        $role = Role::of($class);

        self::assertSame($expected, $role === null ? '' : $role->domain . ' ' . $role->name);
    }
}
