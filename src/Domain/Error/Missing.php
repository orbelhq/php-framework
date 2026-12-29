<?php

declare(strict_types=1);

namespace Orbel\Kernel\Domain\Error;

/** The thing does not exist, or not for the person who asks. */
abstract class Missing extends DomainError {}
