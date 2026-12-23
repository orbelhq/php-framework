<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Attribute;

/**
 * Marks the params of a change: every field may be left out, and the params list only the fields sent, so that
 * `$users->update($id, $params)` changes nothing else.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Partial {}
