<?php

declare(strict_types=1);

namespace Courier\Deliveries\Application;

use Orbel\Application\View;

final readonly class DeliverySettingsView extends View
{
    public function __construct(public string $url, public int $attempts, public bool $isTest) {}
}
