<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Http\Message\OutgoingResponse;

/** A program that signs its requests with a secret of `ada`. */
final readonly class SigningPartner
{
    private const string TYPE = 'application/json';

    /** @param string $nonce each signature has its own one when it is empty */
    private function __construct(
        private KeySite $site,
        public string $id,
        public string $secret,
        private int $created,
        private string $nonce = '',
        private string $leftOut = '',
    ) {}

    public static function of(KeySite $site): self
    {
        $created = $site->call('POST /v1/api-keys', '{"name":"Till","mustSign":true}', $site->signIn('ada'));

        return new self($site, $site->field('id', $created), $site->field('signingSecret', $created), time());
    }

    public function signingAt(int $created): self
    {
        return new self($this->site, $this->id, $this->secret, $created);
    }

    public function signingWithNonce(string $nonce): self
    {
        return new self($this->site, $this->id, $this->secret, $this->created, $nonce);
    }

    public function leavingOut(string $component): self
    {
        return new self($this->site, $this->id, $this->secret, $this->created, leftOut: $component);
    }

    /** @param array<string, string> $changes made after the signature */
    public function send(string $request, string $body = '', array $changes = []): OutgoingResponse
    {
        return $this->site->send($request, $body, [...$this->sign($request, $body), ...$changes]);
    }

    /** @return array<string, string> the headers of the request */
    public function sign(string $request, string $body = ''): array
    {
        $url = ltrim((string) strstr($request, ' '));
        $digest = 'sha-256=:' . base64_encode(hash('sha256', $body, binary: true)) . ':';
        $values = [
            '@method' => (string) strstr($request, ' ', before_needle: true),
            '@authority' => 'api.example.com',
            '@path' => (string) parse_url($url, PHP_URL_PATH),
            '@query' => '?' . parse_url($url, PHP_URL_QUERY),
            'content-type' => self::TYPE,
            'content-digest' => $digest,
        ];
        unset($values[$this->leftOut]);
        $names = '"' . implode('" "', array_keys($values)) . '"';
        $nonce = $this->nonce === '' ? bin2hex(random_bytes(16)) : $this->nonce;
        $parameters = "({$names});created={$this->created};keyid=\"{$this->id}\";nonce=\"{$nonce}\"";

        return [
            'host' => 'api.example.com',
            'content-digest' => $digest,
            'signature-input' => "acme={$parameters}",
            'signature' => $this->signature([...$values, '@signature-params' => $parameters]),
        ];
    }

    /** @param array<string, string> $values */
    private function signature(array $values): string
    {
        $lines = array_map(
            static fn(string $name, string $value): string => "\"{$name}\": {$value}",
            array_keys($values),
            $values,
        );

        return 'acme=:' . base64_encode(hash_hmac('sha256', implode("\n", $lines), $this->secret, binary: true)) . ':';
    }
}
