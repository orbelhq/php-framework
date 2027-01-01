<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Message\ContentDigest;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\Log;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\ApiKeys\Signature\SignatureRefused;
use Orbel\Security\ApiKeys\Signature\SignedRequest;
use Orbel\Security\Authentication;
use Orbel\Security\Crypt;
use Orbel\Security\DecryptionFailed;
use Orbel\Security\Program;

/** `->accepts(SignedRequests::class)`: a program signs each request with a secret that it never sends. */
final readonly class SignedRequests
{
    private const string KEY = 'SELECT id, user_id, last_used_at, signing_secret FROM api_keys '
        . 'WHERE id = ? AND expires_at > ? AND signing_secret IS NOT NULL';

    private const string SPEND = 'INSERT INTO signature_nonces (nonce_hash, ends_at) VALUES (?, ?)';

    /**
     * @internal
     * @param Source $reads for a request that is not in a transaction yet
     */
    public function __construct(private Source $reads, private Transaction $transaction) {}

    /** @internal the clock of the server that cleans can be ahead of the one that checks */
    public static function oldRows(): OldRows
    {
        return new OldRows('signature_nonces', 'nonce_hash', 'ends_at', '5 minutes');
    }

    /** @internal */
    public static function isIn(Request $request): bool
    {
        return $request->has('Signature') || $request->has('Signature-Input');
    }

    /**
     * @internal
     * @param list<string> $headers the ones that the action of this route receives
     * @return ?Authentication null when the signature is refused
     */
    public function authenticate(Request $request, Caller $visitor, array $headers): ?Authentication
    {
        try {
            $signed = self::signed($request);
            $signed->refuseWrongTime($visitor->now);
            $signed->refuseUnsignedParts($headers);
            $key = $this->signingKey($signed, $visitor->now);
        } catch (SignatureRefused $refusal) {
            self::log($refusal, $visitor);

            return null;
        }

        return new Authentication(
            new Caller($visitor->now, $key->text('user_id'), $visitor->address),
            program: ApiKeyCallers::program(self::class, $key),
        );
    }

    /**
     * Outside of the transaction of the action: when it fails, the same signature is still refused (J61).
     *
     * @internal
     */
    public function spendNonce(Request $request, Caller $caller): void
    {
        $signed = SignedRequest::of($request);
        $end = new DateTimeImmutable('@' . ($signed->created + SignedRequest::SECONDS_APART));
        $hash = hash('sha256', "{$signed->keyId}\n{$signed->nonce}");
        $isNew = $this->transaction->run(fn(): bool => $this->transaction->insertOrIgnore(self::SPEND, $hash, $end));

        if (!$isNew) {
            throw self::refusal(new SignatureRefused('The nonce was already used'), $caller);
        }
    }

    /** @internal */
    public static function checkBody(Request $request, int $maxBytes, Caller $caller): void
    {
        if (!ContentDigest::isRight($request->header('Content-Digest'), $request->body->pieces($maxBytes))) {
            throw self::refusal(new SignatureRefused('The body is not the one of its Content-Digest'), $caller);
        }
    }

    private static function signed(Request $request): SignedRequest
    {
        if ($request->has('Authorization') || $request->has('Cookie')) {
            throw new SignatureRefused('The signature comes with Authorization or Cookie');
        }

        return SignedRequest::of($request);
    }

    private function signingKey(SignedRequest $signed, DateTimeImmutable $now): Row
    {
        $key = $this->reads->rows(Statement::of(self::KEY, [$signed->keyId, $now]))[0]
            ?? throw new SignatureRefused('No key that signs has this keyid');
        $signed->refuseWrongSignature(self::secretOf($key));

        return $key;
    }

    private static function secretOf(Row $key): string
    {
        try {
            return Crypt::decrypt($key->text('signing_secret'));
        } catch (DecryptionFailed $failure) {
            throw new SignatureRefused('ENCRYPTION_KEY no longer opens the secret of this key', previous: $failure);
        }
    }

    private static function refusal(SignatureRefused $refusal, Caller $caller): Problem
    {
        self::log($refusal, $caller);

        return Problem::notSignedIn();
    }

    private static function log(SignatureRefused $refusal, Caller $caller): void
    {
        Log::warn('signature.refused', 'A signed request was refused', [
            'event.reason' => $refusal->getMessage(),
            'client.address' => $caller->address,
        ]);
    }
}
