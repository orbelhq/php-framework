<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use LogicException;
use Orbel\Security\Crypt;
use Orbel\Security\DecryptionFailed;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;

final class CryptTest extends TestCase
{
    private const string TEXT = 'the key of another service';

    #[After]
    public static function forgetTheKeys(): void
    {
        Crypt::start([]);
    }

    public function testReadsBackWhatItEncrypted(): void
    {
        Crypt::start([self::key('a')]);

        self::assertSame(self::TEXT, Crypt::decrypt(Crypt::encrypt(self::TEXT)));
    }

    public function testReadsWhatTheOldKeyEncrypted(): void
    {
        Crypt::start([self::key('a')]);
        $encrypted = Crypt::encrypt(self::TEXT);

        Crypt::start([self::key('b'), self::key('a')]);

        self::assertSame(self::TEXT, Crypt::decrypt($encrypted));
    }

    public function testEncryptsWithTheNewKey(): void
    {
        Crypt::start([self::key('b'), self::key('a')]);
        $encrypted = Crypt::encrypt(self::TEXT);

        Crypt::start([self::key('b')]);

        self::assertSame(self::TEXT, Crypt::decrypt($encrypted));
    }

    public function testRefusesAValueWhoseKeyIsGone(): void
    {
        Crypt::start([self::key('a')]);
        $encrypted = Crypt::encrypt(self::TEXT);
        Crypt::start([self::key('b')]);

        $this->expectException(DecryptionFailed::class);

        Crypt::decrypt($encrypted);
    }

    public function testAsksForAKey(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENCRYPTION_KEY');

        Crypt::encrypt(self::TEXT);
    }

    private static function key(string $character): string
    {
        return str_repeat($character, 32);
    }
}
