<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\ProjectStore;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

echo apcu_enabled() ? 'APCu is there' : json_encode(new ProjectStore(new ProjectCache())->takeTurn('title', 60));
