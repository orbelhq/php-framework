<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys\Signature;

use RuntimeException;

/**
 * Its message is only for the logs: the caller never knows why (J62).
 *
 * @internal
 */
final class SignatureRefused extends RuntimeException {}
