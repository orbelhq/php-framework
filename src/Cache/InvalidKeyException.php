<?php

declare(strict_types=1);

namespace Orbel\Cache;

use InvalidArgumentException;
use Psr\SimpleCache\InvalidArgumentException as InvalidArgument;

/**
 * Thrown for an empty key or a key with one of the reserved characters `{}()/\@:`.
 */
final class InvalidKeyException extends InvalidArgumentException implements InvalidArgument {}
