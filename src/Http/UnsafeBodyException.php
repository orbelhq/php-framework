<?php

declare(strict_types=1);

namespace Orbel\Http;

use LogicException;

/**
 * Thrown for a response whose body a browser could run: the application answers `500` instead.
 */
final class UnsafeBodyException extends LogicException {}
