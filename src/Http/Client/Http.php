<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use SensitiveParameter;

/** Calls another service. An answer that is not a success is thrown. */
final class Http
{
    /** A static call, because the client keeps nothing of a request. */
    private static ?HttpClient $client = null;

    /** @internal */
    public static function start(HttpClient $client): void
    {
        self::$client = $client;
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

    /** For a body that is neither JSON nor a form, such as `text/csv`. */
    public static function withBody(#[SensitiveParameter] string $body, string $contentType): HttpRequest
    {
        return self::request()->withBody($body, $contentType);
    }

    private static function request(): HttpRequest
    {
        return new HttpRequest(self::$client ?? throw new LogicException('Nothing can be called before the start.'));
    }
}
