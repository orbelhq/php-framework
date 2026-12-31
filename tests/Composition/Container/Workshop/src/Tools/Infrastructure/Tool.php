<?php

declare(strict_types=1);

namespace Workshop\Tools\Infrastructure;

use Workshop\Tools\Application\Hammer;
use Workshop\Tools\Application\Screwdriver;

abstract readonly class Tool implements Hammer, Screwdriver {}
