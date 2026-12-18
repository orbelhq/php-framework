<?php

declare(strict_types=1);

namespace Orbel\Http;

use BackedEnum;
use DateTimeInterface;
use JsonException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Pure helpers that turn data into JSON responses. Successful bodies use one envelope: `{"data": ...}`.
 */
final class Json
{
    private const FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    public static function ok(mixed $data, int $status = 200): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'], self::encode(['data' => self::normalize($data)]));
    }

    public static function created(mixed $data): ResponseInterface
    {
        return self::ok($data, 201);
    }

    public static function noContent(): ResponseInterface
    {
        return new Response(204);
    }

    /**
     * @throws JsonException when the value cannot be encoded
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /**
     * @return array<mixed>
     *
     * @throws HttpException when the body is not a JSON object or array
     */
    public static function decode(string $json): array
    {
        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'The request body is not valid JSON.');
        }

        if (!is_array($value)) {
            throw new HttpException(400, 'The request body must be a JSON object.');
        }

        return $value;
    }

    private static function normalize(mixed $data): mixed
    {
        if ($data instanceof JsonResource) {
            return self::normalize($data->toArray());
        }

        if ($data instanceof DateTimeInterface) {
            return $data->format(DateTimeInterface::ATOM);
        }

        if ($data instanceof BackedEnum) {
            return $data->value;
        }

        if (is_array($data)) {
            return array_map(self::normalize(...), $data);
        }

        return $data;
    }
}
