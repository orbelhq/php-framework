<?php

declare(strict_types=1);

namespace Orbel\Notifications;

use LogicException;
use Orbel\Application\ActionMethod;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;

/**
 * What the methods of a notification say. They are only read at the start.
 *
 * @internal
 */
final readonly class NotificationChannels
{
    public const string EMAIL = 'toEmail';

    public const string SMS = 'toSms';

    public const string PUSH = 'toPush';

    private const array OF_THE_CORE = [self::EMAIL, self::SMS, self::PUSH];

    public static function isAName(string $method): bool
    {
        return preg_match('/\Ato[A-Z][A-Za-z0-9]*\z/', $method) === 1;
    }

    public static function isOfTheCore(string $method): bool
    {
        return in_array($method, self::OF_THE_CORE, true);
    }

    /**
     * @param class-string $notification
     * @return non-empty-list<string> the names of its public methods
     */
    public static function of(string $notification): array
    {
        $methods = array_filter(
            new ReflectionClass($notification)->getMethods(ReflectionMethod::IS_PUBLIC),
            static fn(ReflectionMethod $method): bool => !$method->isConstructor(),
        );
        array_walk($methods, self::refuseAnotherAnswer(...));
        $names = array_values(array_column($methods, 'name'));

        return $names !== [] ? $names : throw new LogicException(
            "{$notification} has no channel. Write a public method, such as toSms, that returns an SmsMessage (B27).",
        );
    }

    private static function refuseAnotherAnswer(ReflectionMethod $method): void
    {
        $isAMessage = is_subclass_of(self::nameOf($method->getReturnType()), Message::class);

        if (!$isAMessage || !self::isAName($method->name)) {
            throw new LogicException(
                "{$method->class}::{$method->name}() is public, so it is a channel: name it as toSms, and return a "
                . 'message such as an SmsMessage. For a person without an address, `to` is null (B27, B30).',
            );
        }
    }

    /**
     * @param class-string $notification
     * @param class-string $company
     */
    public static function refuseAnotherMessage(string $notification, string $method, string $company): void
    {
        $given = self::nameOf(ActionMethod::of($notification, $method)->method->getReturnType());
        $send = ActionMethod::of($company, 'send');
        $taken = self::nameOf(array_first($send->method->getParameters())?->getType());

        if (!is_a($given, $taken, allow_string: true)) {
            throw new LogicException(
                "{$notification}::{$method}() returns {$given}, and {$send->name()} does not receive it (B31).",
            );
        }
    }

    private static function nameOf(?ReflectionType $type): string
    {
        return $type instanceof ReflectionNamedType ? $type->getName() : '';
    }
}
