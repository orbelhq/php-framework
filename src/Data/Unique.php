<?php

declare(strict_types=1);

namespace Orbel\Data;

use Attribute;

/**
 * Marks a field of a model whose value no other row has, such as an email: a second row with it is a
 * {@see \Orbel\Domain\TakenException}, which the API answers with `422` and the field. The migration gives the column
 * a `UNIQUE` constraint too, which decides between two requests at once.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Unique {}
