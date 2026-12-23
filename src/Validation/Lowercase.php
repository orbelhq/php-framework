<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;

/**
 * Turns a text to lowercase before its rules read it: `Ada@Example.com` is stored, compared and filtered as
 * `ada@example.com`, so that a unique email is one address whatever its case.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Lowercase {}
