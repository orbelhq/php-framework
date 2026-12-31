<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Orbel\Security\SignIn\SignInMethod;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SignInMethodTest extends TestCase
{
    #[TestWith(['Accounts\Users\Application\SignIn', 'password'])]
    #[TestWith(['SignIn', 'password'])]
    #[TestWith(['Accounts\Badges\Application\SignInWithBadge', 'badge'])]
    #[TestWith(['Accounts\Badges\Application\SignInWithEmployeeCard', 'employee_card'])]
    #[TestDox('$action signs in with "$method"')]
    public function testComesFromTheNameOfTheAction(string $action, string $method): void
    {
        self::assertSame($method, SignInMethod::of($action));
    }

    #[TestWith(['Accounts\Users\Application\ChangePassword'])]
    #[TestWith(['Accounts\Users\Application\SignInWith'])]
    #[TestWith(['Accounts\Users\Application\SignInWithout'])]
    #[TestWith(['Accounts\SignIn\OpenDoor'])]
    #[TestDox('$action opens no session')]
    public function testIsEmptyForAnotherName(string $action): void
    {
        self::assertSame('', SignInMethod::of($action));
    }

    public function testHas30CharactersAtMost(): void
    {
        $longest = str_repeat('a', 29);

        self::assertSame("b{$longest}", SignInMethod::of("SignInWithB{$longest}"));
        self::assertSame('', SignInMethod::of("SignInWithB{$longest}a"));
        self::assertSame('', SignInMethod::of('SignInWith' . str_repeat('Card', 6) . 'A'));
    }
}
