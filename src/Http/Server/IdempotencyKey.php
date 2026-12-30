<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Security\Encrypter;
use Orbel\Validation\Fault;
use SensitiveParameter;

/** @internal */
final readonly class IdempotencyKey
{
    /** The database cannot read the response with it. */
    public string $hash;

    public Encrypter $encrypter;

    private function __construct(#[SensitiveParameter] private string $key, Caller $caller)
    {
        $this->hash = hash('sha256', "{$key}\n{$caller->id}");
        $this->encrypter = new Encrypter($key, 'orbel idempotency');
    }

    public static function isIn(Request $request): bool
    {
        return $request->method === 'POST' && $request->header('Idempotency-Key') !== '';
    }

    public static function of(Request $request, Caller $caller): ?self
    {
        if (!self::isIn($request)) {
            return null;
        }

        $key = $request->header('Idempotency-Key');

        // It decrypts the stored response, so nobody must be able to guess it.
        if (strlen($key) < 32) {
            throw new Problem(
                422,
                'idempotency_key_too_short',
                'Idempotency-Key has 32 to 255 characters drawn at random, such as a UUID.',
            );
        }

        if (preg_match('/\A[\x21-\x7e]{32,255}\z/', $key) !== 1) {
            $fault = new Fault('Idempotency-Key', 'wrong_format', 'must have 32 to 255 visible characters');

            throw Problem::invalid([$fault]);
        }

        return new self($key, $caller);
    }

    /** The body can hold a password. Without the key, nobody can guess it from what the database holds. */
    public function requestHash(Request $request, int $maxBytes): string
    {
        return hash_hmac('sha256', $request->fingerprint($maxBytes), $this->key);
    }
}
