<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use DomainException;

/**
 * An error of a domain that imports nothing of Orbel.
 */
final class StaleDraft extends DomainException {}
