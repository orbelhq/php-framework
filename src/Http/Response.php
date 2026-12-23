<?php

declare(strict_types=1);

namespace Orbel\Http;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;
use Override;
use ReflectionClass;
use ReflectionProperty;

/**
 * The JSON of a model, the public contract of the API: a field that is not declared here is never sent.
 *
 * ```php
 * // @extends Response<User>
 * final class UserResponse extends Response
 * {
 *     public int $id;
 *     public string $email;
 * }
 *
 * return UserResponse::of($user);
 * ```
 *
 * Each property takes the value of the property of the model that has its name. A computed field is set after:
 *
 * ```php
 * public static function of(object $model): static
 * {
 *     $response = parent::of($model);
 *     $response->total = $model->price * $model->quantity;
 *
 *     return $response;
 * }
 * ```
 *
 * A model with a version gives it as the `ETag`, which a client sends back in `If-Match`. Set it in `of()` too, so that
 * each route shows the same one: `return parent::of($model)->etag($model->version);`.
 *
 * @template T of object
 */
abstract class Response implements JsonSerializable
{
    private ?string $tag = null;

    final public function __construct() {}

    /**
     * The response of a model.
     *
     * @param T $model
     *
     * @return static
     */
    public static function of(object $model): static
    {
        /** @var static<T> $response the model gives its type */
        $response = new static();
        $values = get_object_vars($model);

        foreach (self::properties() as $property) {
            if (array_key_exists($property->getName(), $values)) {
                $property->setValue($response, $values[$property->getName()]);
            }
        }

        return $response;
    }

    /**
     * Names the version of the model, the `ETag` of a `GET`, of a change, of a creation and of an action such as
     * `POST /orders/{id}/pay`: version 3 is `"3"`.
     *
     * @throws InvalidArgumentException when the version holds a space, a quote or a control character
     */
    final public function etag(int|string $version): static
    {
        $this->tag = ETag::version($version);

        return $this;
    }

    /**
     * The tag of the version, or null when the response names none.
     *
     * @internal
     */
    final public function tag(): ?string
    {
        return $this->tag;
    }

    /**
     * @return list<ReflectionProperty>
     */
    private static function properties(): array
    {
        return new ReflectionClass(static::class)->getProperties(ReflectionProperty::IS_PUBLIC);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws LogicException when a field was never set: the model has no property of this name
     */
    #[Override]
    final public function jsonSerialize(): array
    {
        $values = [];

        foreach (self::properties() as $property) {
            $values[$property->getName()] = $property->isInitialized($this)
                ? self::written($property->getValue($this))
                : throw new LogicException(sprintf('%s::$%s is never set.', static::class, $property->getName()));
        }

        return $values;
    }

    /**
     * A date is written in UTC: `2026-12-31T20:00:00Z`. JSON itself writes an enum by its value.
     */
    private static function written(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => self::utc($value),
            is_array($value) => array_map(self::written(...), $value),
            default => $value,
        };
    }

    private static function utc(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
