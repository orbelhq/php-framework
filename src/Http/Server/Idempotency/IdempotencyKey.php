<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Idempotency;

use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Routing\Route;
use Orbel\Security\Encrypter;
use Orbel\Validation\Fault;
use SensitiveParameter;

/** @internal */
final readonly class IdempotencyKey
{
    /** PHP stops a request that is too long a little after its limit. */
    private const int SECONDS_TO_STOP = 5;

    /** Nobody can read the response with it. */
    public string $hash;

    public Encrypter $encrypter;

    /** The body can hold a password. Without the key, nobody can guess it from what is stored. */
    public string $requestHash;

    /** After them, the request with this key does not run any more. */
    public int $secondsToAnswer;

    /** @param string $fingerprint the one of the request */
    public function __construct(#[SensitiveParameter] string $key, Caller $caller, string $fingerprint, Route $route)
    {
        self::check($key);
        $this->hash = hash('sha256', "{$key}\n{$caller->id}");
        $this->requestHash = hash_hmac('sha256', $fingerprint, $key);
        $this->encrypter = new Encrypter($key, 'orbel idempotency');
        $this->secondsToAnswer = RouteTime::mostSecondsOf($route) + self::SECONDS_TO_STOP;
    }

    public static function isIn(Request $request): bool
    {
        return $request->method === 'POST' && $request->header('Idempotency-Key') !== '';
    }

    private static function check(#[SensitiveParameter] string $key): void
    {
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
    }
}
