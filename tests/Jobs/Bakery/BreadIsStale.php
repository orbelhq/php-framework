<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Bakery;

use Orbel\Domain\Error\Conflict;

final class BreadIsStale extends Conflict {}
