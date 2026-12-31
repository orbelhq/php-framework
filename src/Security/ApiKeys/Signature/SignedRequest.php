<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys\Signature;

use DateTimeImmutable;
use Orbel\Http\Message\Request;
use SensitiveParameter;

/**
 * A request that its caller signed with `hmac-sha256` (RFC 9421).
 *
 * @internal
 */
final readonly class SignedRequest
{
    /** The clocks of the caller and of this server can differ (J60). */
    public const int SECONDS_APART = 300;

    private const string ALGORITHM = 'hmac-sha256';

    private const string NONCE = '/\A.{22,64}\z/';

    private const array ALWAYS_SIGNED = ['@method', '@authority', '@path', '@query'];

    /** What changes the effect of a request, as soon as it is sent (J59). */
    private const array SIGNED_WHEN_SENT = [
        'content-type', 'content-digest', 'idempotency-key', 'if-match', 'if-none-match',
    ];

    private function __construct(
        private Request $request,
        private SignatureInput $input,
        public string $keyId,
        public string $nonce,
        public int $created,
    ) {}

    /** @throws SignatureRefused when something is missing: no question was asked to the database yet */
    public static function of(Request $request): self
    {
        $input = SignatureInput::of($request->header('Signature-Input'));
        [$keyId, $nonce, $created] = [$input->text('keyid'), $input->text('nonce'), $input->number('created')];

        if ($keyId === null || $created === null || preg_match(self::NONCE, (string) $nonce) !== 1) {
            throw new SignatureRefused('created, keyid and nonce are required, and a nonce has 22 to 64 characters');
        }

        if (($input->text('alg') ?? self::ALGORITHM) !== self::ALGORITHM) {
            throw new SignatureRefused('The algorithm is not hmac-sha256');
        }

        return new self($request, $input, $keyId, (string) $nonce, $created);
    }

    /** @throws SignatureRefused */
    public function refuseWrongTime(DateTimeImmutable $now): void
    {
        $time = $now->getTimestamp();

        if (abs($time - $this->created) > self::SECONDS_APART) {
            throw new SignatureRefused('The signature is more than 5 minutes away from the time of this server');
        }

        if ($time > ($this->input->number('expires') ?? $time)) {
            throw new SignatureRefused('The signature is over');
        }
    }

    /**
     * @param list<string> $headers the ones that the action of this route receives
     * @throws SignatureRefused
     */
    public function refuseUnsignedParts(array $headers): void
    {
        $names = [...self::SIGNED_WHEN_SENT, ...array_map(strtolower(...), $headers)];
        $sent = array_filter($names, $this->request->has(...));
        $unsigned = array_diff([...self::ALWAYS_SIGNED, ...$sent], $this->input->components);

        if ($unsigned !== []) {
            throw new SignatureRefused('The signature leaves out ' . implode(', ', $unsigned));
        }
    }

    /** @throws SignatureRefused */
    public function refuseWrongSignature(#[SensitiveParameter] string $secret): void
    {
        $expected = hash_hmac('sha256', $this->base(), $secret, binary: true);
        $written = "{$this->input->label}=:" . base64_encode($expected) . ':';

        if (!hash_equals($written, $this->request->header('Signature'))) {
            throw new SignatureRefused('The signature is not the one of this request and of this key');
        }
    }

    /** @return string what is signed (RFC 9421, 2.5) */
    private function base(): string
    {
        $lines = array_map(
            fn(string $component): string => "\"{$component}\": {$this->value($component)}\n",
            $this->input->components,
        );

        return implode('', $lines) . "\"@signature-params\": {$this->input->serialized()}";
    }

    private function value(string $component): string
    {
        return match ($component) {
            '@method' => $this->request->method,
            '@authority' => $this->authority(),
            '@path' => $this->request->path,
            '@query' => "?{$this->request->query}",
            default => $this->request->has($component)
                ? $this->request->header($component)
                : throw new SignatureRefused("{$component} is signed, and this request does not have it"),
        };
    }

    /** Without the usual port of `http` and `https`. */
    private function authority(): string
    {
        return (string) preg_replace('/:(?:80|443)\z/', '', strtolower($this->request->header('Host')));
    }
}
