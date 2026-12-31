<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use CURLStringFile;
use LogicException;
use Orbel\Files\FileContent;
use SensitiveParameter;

/** Each `with…()` gives another one, so a gateway can write once what comes back at each call. */
final class HttpRequest
{
    public string $body {
        get => $this->content->text ?? '';
    }

    /** @var array<string, int|string> */
    public array $form {
        get => $this->content->form ?? [];
    }

    /** @var array<string, FileContent> by field */
    public array $files {
        get => $this->content->files ?? [];
    }

    /** @internal */
    public function __construct(
        private readonly Client $client,
        public readonly string $method = '',
        public readonly string $url = '',
        private readonly RequestHeaders $headers = new RequestHeaders(),
        private readonly string $query = '',
        private readonly ?RequestBody $content = null,
        /** @internal */
        public readonly CallOptions $options = new CallOptions(),
    ) {}

    public function get(string $url): HttpResponse
    {
        return $this->send('GET', $url, null);
    }

    public function head(string $url): HttpResponse
    {
        return $this->send('HEAD', $url, null);
    }

    /** @param ?array<mixed> $json */
    public function post(string $url, ?array $json = null): HttpResponse
    {
        return $this->send('POST', $url, $json);
    }

    /** @param ?array<mixed> $json */
    public function put(string $url, ?array $json = null): HttpResponse
    {
        return $this->send('PUT', $url, $json);
    }

    /** @param ?array<mixed> $json */
    public function patch(string $url, ?array $json = null): HttpResponse
    {
        return $this->send('PATCH', $url, $json);
    }

    /** @param ?array<mixed> $json */
    public function delete(string $url, ?array $json = null): HttpResponse
    {
        return $this->send('DELETE', $url, $json);
    }

    /** @param array<string, string> $headers */
    public function withHeaders(#[SensitiveParameter] array $headers): self
    {
        return clone($this, ['headers' => $this->headers->with($headers)]);
    }

    public function withToken(#[SensitiveParameter] string $token): self
    {
        return $this->withHeaders(['Authorization' => "Bearer {$token}"]);
    }

    public function withBasicAuth(#[SensitiveParameter] string $user, #[SensitiveParameter] string $password): self
    {
        return $this->withHeaders(['Authorization' => 'Basic ' . base64_encode("{$user}:{$password}")]);
    }

    /** @param array<string, int|string> $query */
    public function withQuery(array $query): self
    {
        $added = http_build_query($query, encoding_type: PHP_QUERY_RFC3986);

        return clone($this, ['query' => ltrim("{$this->query}&{$added}", '&')]);
    }

    /** @param array<string, int|string> $form */
    public function withForm(#[SensitiveParameter] array $form): self
    {
        return $this->carrying(RequestBody::form($form));
    }

    /** Sent as `multipart/form-data`, with the fields of `withForm()` and the other files. */
    public function withFile(string $field, FileContent $file): self
    {
        return $this->carrying(RequestBody::file($field, $file));
    }

    /** For a body that is neither JSON nor a form, such as `text/csv`. */
    public function withBody(#[SensitiveParameter] string $body, string $contentType): self
    {
        return $this->withHeaders(['Content-Type' => $contentType])->carrying(RequestBody::text($body, $contentType));
    }

    /** `withTimeout('2 minutes')`: only in background work, and never longer than the job. */
    public function withTimeout(string $duration): self
    {
        return clone($this, ['options' => $this->options->withTimeout($duration)]);
    }

    /** Only in background work. A larger answer sets the job aside. */
    public function withMaxMegabytes(int $megabytes): self
    {
        return clone($this, ['options' => $this->options->withMaxMegabytes($megabytes)]);
    }

    /** @internal */
    public function toSubscriber(): self
    {
        return clone($this, ['options' => $this->options->toSubscriber()]);
    }

    public function header(string $name): string
    {
        return $this->headers->value($name);
    }

    /**
     * RFC 9110 says that these methods do the same thing once or several times.
     *
     * @internal
     */
    public function canBeRepeated(): bool
    {
        return $this->onlyReads()
            || in_array($this->method, ['PUT', 'DELETE'], true)
            || $this->header('Idempotency-Key') !== '';
    }

    /** @internal */
    public function onlyReads(): bool
    {
        return in_array($this->method, ['GET', 'HEAD'], true);
    }

    /**
     * @internal
     * @return list<string>
     */
    public function headerLines(): array
    {
        return $this->headers->lines();
    }

    /**
     * @internal
     * @return string|array<string, int|string|CURLStringFile>
     */
    public function bodyForCurl(): string|array
    {
        return $this->content?->forCurl() ?? '';
    }

    /** @return array{method: string, url: string} never a value that opens the service (B46) */
    public function __debugInfo(): array
    {
        return ['method' => $this->method, 'url' => $this->url];
    }

    /** @param ?array<mixed> $json */
    private function send(string $method, string $url, ?array $json): HttpResponse
    {
        $request = $json === null ? $this : $this->carrying(RequestBody::json($json));

        if ($request->content !== null && in_array($method, ['GET', 'HEAD'], true)) {
            throw new LogicException("A call with {$method} has no body. Say what you want in withQuery() (B45).");
        }

        return $this->client->send(clone($request, [
            'method' => $method,
            'url' => $this->withItsQuery($url),
            'headers' => $request->content?->addTypeTo($this->headers) ?? $this->headers,
        ]));
    }

    private function withItsQuery(string $url): string
    {
        // What follows the sign # is for a browser: it is never sent.
        $address = explode('#', $url, 2)[0];
        $sign = str_contains($address, '?') ? '&' : '?';

        return $this->query === '' ? $address : "{$address}{$sign}{$this->query}";
    }

    private function carrying(RequestBody $content): self
    {
        return clone($this, ['content' => $this->content?->joinedWith($content) ?? $content]);
    }
}
