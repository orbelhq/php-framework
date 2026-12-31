<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Webhooks;

use InvalidArgumentException;
use Orbel\Http\Webhooks\SendingKeys;
use Orbel\Http\Webhooks\WebhookTarget;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SendingKeysTest extends TestCase
{
    private const string KEY = 'the-key-of-the-webhooks-of-a-shop';

    private const string NEXT_KEY = 'the-next-key-of-the-webhooks-of-a-shop';

    public function testGivesASecretInTheFormatOfTheStandard(): void
    {
        $secret = SendingKeys::of(self::KEY)->secretFor(self::target('shop'));

        self::assertStringStartsWith('whsec_', $secret);
        self::assertSame(32, strlen((string) base64_decode(substr($secret, 6), true)));
    }

    /** A new version of the core gives the same secrets, because the targets keep them. */
    public function testNeverChangesTheSecretOfATarget(): void
    {
        self::assertSame('whsec_PBJmdhnOc93vf8Mpp867XJwohPq2FyYwwkML62tsiUE=', self::shown(self::KEY, 1));
    }

    public function testGivesEachTargetItsOwnSecret(): void
    {
        $keys = SendingKeys::of(self::KEY);

        self::assertNotSame($keys->secretFor(self::target('shop')), $keys->secretFor(self::target('bank')));
    }

    public function testShowsTheSecretOfTheNewKey(): void
    {
        self::assertSame(
            SendingKeys::of(self::NEXT_KEY)->secretFor(self::target('shop')),
            SendingKeys::of(self::NEXT_KEY . ',' . self::KEY)->secretFor(self::target('shop')),
        );
    }

    public function testSignsWithTheFirstSecretAlone(): void
    {
        self::assertSame([self::shown(self::KEY, 1)], self::secrets(self::KEY, 1));
    }

    public function testSignsWithTheNewSecretAndTheOneBefore(): void
    {
        self::assertSame([self::shown(self::KEY, 3), self::shown(self::KEY, 2)], self::secrets(self::KEY, 3));
    }

    public function testSignsWithBothSecretsOfBothKeys(): void
    {
        self::assertSame(
            [
                self::shown(self::NEXT_KEY, 2),
                self::shown(self::NEXT_KEY, 1),
                self::shown(self::KEY, 2),
                self::shown(self::KEY, 1),
            ],
            self::secrets(self::NEXT_KEY . ', ' . self::KEY, 2),
        );
    }

    #[TestWith([''], 'none')]
    #[TestWith(['a-key-that-has-31-characters-ab'], 'one that is too short')]
    #[TestWith([self::KEY . ',short'], 'an old one that is too short')]
    #[TestWith([self::KEY . ',' . self::KEY . ',' . self::KEY], 'three')]
    public function testRefusesWrongKeysWithoutShowingThem(string $setting): void
    {
        try {
            SendingKeys::of($setting);
            self::fail('They are accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString('WEBHOOK_SENDING_KEY', $refusal->getMessage());
            self::assertStringNotContainsString('-key', $refusal->getMessage());
        }
    }

    private static function shown(string $key, int $secretNumber): string
    {
        return SendingKeys::of($key)->secretFor(self::target('shop', $secretNumber));
    }

    /** @return list<string> */
    private static function secrets(string $setting, int $secretNumber): array
    {
        $secrets = SendingKeys::of($setting)->secretsOf('shop', $secretNumber);

        return array_map(static fn(string $secret): string => 'whsec_' . base64_encode($secret), $secrets);
    }

    private static function target(string $id, int $secretNumber = 1): WebhookTarget
    {
        return new WebhookTarget($id, 'https://shop.example.com', $secretNumber);
    }
}
