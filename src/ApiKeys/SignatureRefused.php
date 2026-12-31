<?php

declare(strict_types=1);

namespace Orbel\ApiKeys;

use RuntimeException;

/**
 * Its message is only for the logs: the caller never knows why (J62).
 *
 * @internal
 */
final class SignatureRefused extends RuntimeException {}
