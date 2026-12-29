<?php

declare(strict_types=1);

namespace Orbel\Domain\Error;

/** What the action needs does not exist, such as an unknown country. */
abstract class Missing extends DomainError {}
