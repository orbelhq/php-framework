<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Security\DecryptionFailed;
use Orbel\Security\Encrypter;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EncrypterTest extends TestCase
{
    private const string TEXT = 'Zoë has 3 parcels';

    public function testReadsWhatItEncrypted(): void
    {
        $encrypter = new Encrypter('a secret', 'the tests');

        self::assertSame(self::TEXT, $encrypter->decrypt($encrypter->encrypt(self::TEXT)));
    }

    public function testNeverWritesTheSameTextTwiceInTheSameWay(): void
    {
        $encrypter = new Encrypter('a secret', 'the tests');

        self::assertNotSame($encrypter->encrypt(self::TEXT), $encrypter->encrypt(self::TEXT));
    }

    public function testRefusesATextOfAnotherSecret(): void
    {
        $this->expectException(RuntimeException::class);

        new Encrypter('another', 'the tests')->decrypt(new Encrypter('a secret', 'the tests')->encrypt(self::TEXT));
    }

    public function testRefusesATextOfAnotherUse(): void
    {
        $this->expectException(RuntimeException::class);

        new Encrypter('a secret', 'the logs')->decrypt(new Encrypter('a secret', 'the tests')->encrypt(self::TEXT));
    }

    #[TestWith([''], 'nothing')]
    #[TestWith(['not-encrypted'], 'not in base64')]
    #[TestWith(['AAAAAAAAAAAAAAAAAAAAAA=='], 'a short tag')]
    public function testRefusesWhatItDidNotWrite(string $text): void
    {
        $this->expectException(DecryptionFailed::class);

        new Encrypter('a secret', 'the tests')->decrypt($text);
    }

    public function testRefusesASecondWritingOfTheSameBytes(): void
    {
        $encrypter = new Encrypter('a secret', 'the tests');
        $encrypted = $encrypter->encrypt('');
        $this->expectException(DecryptionFailed::class);

        $encrypter->decrypt("{$encrypted}\n");
    }

    public function testRefusesATextThatWasChanged(): void
    {
        $encrypter = new Encrypter('a secret', 'the tests');
        $bytes = (string) base64_decode($encrypter->encrypt(self::TEXT), true);
        $bytes[-1] = chr(ord($bytes[-1]) ^ 1);
        $this->expectException(RuntimeException::class);

        $encrypter->decrypt(base64_encode($bytes));
    }
}
