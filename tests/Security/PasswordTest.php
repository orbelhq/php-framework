<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Closure;
use Orbel\Security\Password;
use Orbel\Security\PrivateFolder;
use Orbel\Security\WeakPassword;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

final class PasswordTest extends TestCase
{
    private const string TEXT = 'correct horse battery';

    public function testKeepsAHashOfArgon2idWithTheCostOfTheRule(): void
    {
        self::assertStringStartsWith('$argon2id$v=19$m=19456,t=2,p=1$', Password::hash(self::TEXT));
    }

    #[TestWith([self::TEXT, true], 'the right one')]
    #[TestWith([self::TEXT . ' ', false], 'one more space')]
    #[TestWith(['Correct horse battery', false], 'another case')]
    #[TestWith(['', false], 'an empty one')]
    public function testVerifiesAPassword(string $text, bool $isRight): void
    {
        self::assertSame($isRight, Password::verify($text, Password::hash(self::TEXT)));
    }

    #[TestWith([null], 'nobody')]
    #[TestWith([''], 'somebody without a password')]
    public function testIsFalseWithoutAHash(?string $hash): void
    {
        self::assertFalse(Password::verify(self::TEXT, $hash));
    }

    /** Without this work, an answer would come more than a hundred times faster. */
    #[TestWith([null], 'nobody')]
    #[TestWith([''], 'somebody without a password')]
    public function testWorksAsMuchWithoutAHash(?string $absent): void
    {
        $hash = Password::hash(self::TEXT);
        $withAHash = min(self::times(static fn(): bool => Password::verify('wrong', $hash)));
        $withoutAHash = min(self::times(static fn(): bool => Password::verify('wrong', $absent)));

        self::assertGreaterThan($withAHash / 5, $withoutAHash);
        $hashOfNobody = new ReflectionClassConstant(Password::class, 'HASH_OF_NOBODY')->getValue();
        self::assertIsString($hashOfNobody);
        self::assertSame(password_get_info($hash), password_get_info($hashOfNobody));
    }

    /** @param Closure(): mixed $work */
    #[DataProvider('heavyWork')]
    public function testWaitsWhileFourOthersWork(Closure $work): void
    {
        $code = 'foreach (range(1, 4) as $n) { $f[$n] = fopen("$argv[1]-$n", "c"); flock($f[$n], LOCK_EX); }'
            . 'echo "ready"; usleep(300_000);';
        $places = PrivateFolder::in(sys_get_temp_dir()) . '/' . getmypid() . '-password';
        $others = proc_open([PHP_BINARY, '-r', $code, $places], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($others);
        self::assertSame('ready', fread($pipes[1] ?? self::fail(), 5));

        self::assertGreaterThan(250_000_000, max(self::times($work)));
        proc_close($others);
    }

    /** @return iterable<string, array{Closure(): mixed}> */
    public static function heavyWork(): iterable
    {
        yield 'to hash' => [static fn(): string => Password::hash(self::TEXT)];
        yield 'to verify' => [static fn(): bool => Password::verify(self::TEXT, password_hash('x', PASSWORD_ARGON2ID))];
    }

    #[DataProvider('weakPasswords')]
    public function testRefusesAWeakPassword(string $text): void
    {
        $this->expectException(WeakPassword::class);

        Password::hash($text);
    }

    /** @return iterable<string, array{string}> */
    public static function weakPasswords(): iterable
    {
        yield 'eleven characters' => [str_repeat('é', 11)];
        yield 'more than 128 characters' => [str_repeat('é', 129)];
        yield 'the first one of the list' => ['000000000000'];
        yield 'a well known one' => ['1q2w3e4r5t6y'];
        yield 'a well known one in capitals' => ['QWERTY123456'];
        yield 'a well known one of another alphabet' => ['ЙЦУКЕНГШЩЗХЪ'];
    }

    #[TestWith([12], 'the shortest')]
    #[TestWith([128], 'the longest')]
    public function testCountsTheCharactersAndNotTheBytes(int $length): void
    {
        $text = mb_substr(str_repeat('ab7é', $length), 0, $length);

        self::assertTrue(Password::verify($text, Password::hash($text)));
    }

    public function testGeneratesPasswordsThatItAccepts(): void
    {
        [$one, $other] = [Password::generate(), Password::generate()];

        self::assertNotSame($one, $other);
        self::assertTrue(Password::verify($one, Password::hash($one)));
    }

    /**
     * @param Closure(): mixed $work
     * @return non-empty-list<int>
     */
    private static function times(Closure $work): array
    {
        return array_map(static function () use ($work): int {
            $start = hrtime(true);
            $work();

            return hrtime(true) - $start;
        }, range(1, 3));
    }
}
