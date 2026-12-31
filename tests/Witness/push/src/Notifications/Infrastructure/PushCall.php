<?php

declare(strict_types=1);

namespace Accounts\Notifications\Infrastructure;

use Orbel\Http\Client\Http;
use Orbel\Http\Client\ServiceFailed;
use Orbel\Notifications\PushMessage;
use Orbel\Notifications\UnknownDevice;

/** Both companies speak the same language. */
final readonly class PushCall
{
    private const int NOT_FOUND = 404;

    public static function send(string $url, PushMessage $push): void
    {
        try {
            Http::post($url, ['to' => $push->to, 'title' => $push->title, 'text' => $push->text]);
        } catch (ServiceFailed $refusal) {
            throw self::isUnregistered($refusal) ? new UnknownDevice() : $refusal;
        }
    }

    private static function isUnregistered(ServiceFailed $refusal): bool
    {
        $answer = $refusal->response;

        return $answer?->status === self::NOT_FOUND
            && json_validate($answer->body)
            && $answer->json() === ['error' => 'unregistered'];
    }
}
