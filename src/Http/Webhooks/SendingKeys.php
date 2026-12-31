<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Gives each target its own secret, that no table holds (B20).
 *
 * @internal
 */
final readonly class SendingKeys
{
    private const int LEAST_LENGTH = 32;

    private const int MOST_KEYS = 2;

    private const int SECRET_BYTES = 32;

    /** @param non-empty-list<string> $keys the new one, then the old one while it changes */
    private function __construct(private array $keys) {}

    public static function of(#[SensitiveParameter] string $setting): self
    {
        $keys = array_map(trim(...), explode(',', $setting));
        $isShort = array_any($keys, static fn(string $key): bool => strlen($key) < self::LEAST_LENGTH);

        return !$isShort && count($keys) <= self::MOST_KEYS ? new self($keys) : throw new InvalidArgumentException(
            'This project sends webhooks, and WEBHOOK_SENDING_KEY is missing or wrong. Give 32 characters at least, '
            . 'such as the ones of: openssl rand -base64 32. To change it, write the new one, a comma, then the old '
            . 'one (B20).',
        );
    }

    /** @return string what the target needs to check a webhook, from the new key */
    public function secretFor(WebhookTarget $target): string
    {
        $secret = self::secret($this->keys[0], $target->id, $target->secretNumber);

        return StandardSignature::PREFIX . base64_encode($secret);
    }

    /** @return non-empty-list<string> the secrets that the target can still have */
    public function secretsOf(string $targetId, int $secretNumber): array
    {
        $secrets = [];

        foreach ($this->keys as $key) {
            foreach (range($secretNumber, max(1, $secretNumber - 1)) as $number) {
                $secrets[] = self::secret($key, $targetId, $number);
            }
        }

        return $secrets;
    }

    private static function secret(#[SensitiveParameter] string $key, string $targetId, int $number): string
    {
        return hash_hkdf('sha256', $key, self::SECRET_BYTES, "webhook:{$targetId}:{$number}");
    }
}
