<?php

declare(strict_types=1);

namespace Orbel\Webhooks;

use InvalidArgumentException;
use Override;
use SensitiveParameter;

/**
 * The signature `v1` of https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md.
 *
 * @internal
 */
final readonly class StandardSignature implements WebhookSignature
{
    private const string PREFIX = 'whsec_';

    #[Override]
    public function verify(WebhookRequest $request, #[SensitiveParameter] string $secret): ?ReceivedWebhook
    {
        [$id, $time] = [$request->header('webhook-id'), $request->header('webhook-timestamp')];
        $expected = 'v1,' . base64_encode(
            hash_hmac('sha256', "{$id}.{$time}.{$request->body}", self::key($secret), binary: true),
        );
        $signatures = explode(' ', $request->header('webhook-signature'));
        $isSigned = array_any($signatures, static fn(string $given): bool => hash_equals($expected, $given));

        if (!$isSigned || $id === '' || !$request->isRecent($time)) {
            return null;
        }

        $message = $request->exactJson();

        return new ReceivedWebhook($id, $message['type'] ?? null, $message['data'] ?? null);
    }

    /** @throws InvalidArgumentException when it is not written as `whsec_`, then base64 */
    public static function key(#[SensitiveParameter] string $secret): string
    {
        $isWritten = str_starts_with($secret, self::PREFIX);
        $key = $isWritten ? (string) base64_decode(substr($secret, strlen(self::PREFIX)), strict: true) : '';

        return $key !== '' ? $key : throw new InvalidArgumentException(
            'Write whsec_, then the key in base64, as the service gives it',
        );
    }
}
