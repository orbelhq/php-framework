<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use Orbel\Application\Json;
use Orbel\Files\FileContent;
use SensitiveParameter;

/** Calls another service. An answer that is not a success is thrown. */
final class Http
{
    /** A static call, because the client keeps nothing of a request. */
    private static ?Client $client = null;

    /** It stays when the application starts, because a test never calls a real service. */
    private static ?FakeClient $fake = null;

    /** @internal */
    public static function start(Client $client): void
    {
        self::$client = $client;
    }

    /** @internal The answer of a test never serves the next one. */
    public static function stopFaking(): void
    {
        self::$fake = null;
    }

    /**
     * In a test: every call receives this answer, and nothing leaves. `sent()` starts again from zero.
     *
     * @param array<mixed>|string $body an array is written in JSON
     * @param array<string, string> $headers
     */
    public static function fake(int $status = 200, array|string $body = '', array $headers = []): void
    {
        $text = is_array($body) ? Json::text($body) : $body;
        self::$fake = new FakeClient(new HttpResponse($status, $text, array_change_key_case($headers)));
    }

    /** @return list<HttpRequest> what left since `fake()`, in order */
    public static function sent(): array
    {
        return self::$fake->sent ?? throw new LogicException('Write Http::fake() first: it keeps the calls (B4).');
    }

    public static function get(string $url): HttpResponse
    {
        return self::request()->get($url);
    }

    public static function head(string $url): HttpResponse
    {
        return self::request()->head($url);
    }

    /** @param ?array<mixed> $json */
    public static function post(string $url, ?array $json = null): HttpResponse
    {
        return self::request()->post($url, $json);
    }

    /** @param ?array<mixed> $json */
    public static function put(string $url, ?array $json = null): HttpResponse
    {
        return self::request()->put($url, $json);
    }

    /** @param ?array<mixed> $json */
    public static function patch(string $url, ?array $json = null): HttpResponse
    {
        return self::request()->patch($url, $json);
    }

    /** @param ?array<mixed> $json */
    public static function delete(string $url, ?array $json = null): HttpResponse
    {
        return self::request()->delete($url, $json);
    }

    /** @param array<string, string> $headers */
    public static function withHeaders(#[SensitiveParameter] array $headers): HttpRequest
    {
        return self::request()->withHeaders($headers);
    }

    public static function withToken(#[SensitiveParameter] string $token): HttpRequest
    {
        return self::request()->withToken($token);
    }

    public static function withBasicAuth(
        #[SensitiveParameter]
        string $user,
        #[SensitiveParameter]
        string $password,
    ): HttpRequest {
        return self::request()->withBasicAuth($user, $password);
    }

    /** @param array<string, int|string> $query */
    public static function withQuery(array $query): HttpRequest
    {
        return self::request()->withQuery($query);
    }

    /** @param array<string, int|string> $form */
    public static function withForm(#[SensitiveParameter] array $form): HttpRequest
    {
        return self::request()->withForm($form);
    }

    /** Sent as `multipart/form-data`, with the fields of `withForm()` and the other files. */
    public static function withFile(string $field, FileContent $file): HttpRequest
    {
        return self::request()->withFile($field, $file);
    }

    /** For a body that is neither JSON nor a form, such as `text/csv`. */
    public static function withBody(#[SensitiveParameter] string $body, string $contentType): HttpRequest
    {
        return self::request()->withBody($body, $contentType);
    }

    /** `withTimeout('2 minutes')`: only in background work, and never longer than the job. */
    public static function withTimeout(string $duration): HttpRequest
    {
        return self::request()->withTimeout($duration);
    }

    /** Only in background work. A larger answer sets the job aside. */
    public static function withMaxMegabytes(int $megabytes): HttpRequest
    {
        return self::request()->withMaxMegabytes($megabytes);
    }

    private static function request(): HttpRequest
    {
        return new HttpRequest(self::$fake ?? self::$client ?? throw new LogicException(
            'Nothing is called before the start of the server. In a test, write Http::fake() first (B4).',
        ));
    }
}
