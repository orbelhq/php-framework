<?php

declare(strict_types=1);

namespace Orbel\Data;

use Attribute;

/**
 * Marks what a domain stores, such as an entity of an ORM. Orbel never sends it: a route that answers one is refused,
 * as its response is the public contract. PHPStan, with the Orbel extension, knows that its properties are filled
 * without a constructor.
 *
 * ```php
 * #[Model]
 * #[Entity]
 * final class User
 * {
 *     #[Id, GeneratedValue, Column]
 *     public private(set) int $id;
 *
 *     #[Column]
 *     public private(set) string $email;
 * }
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Model {}
