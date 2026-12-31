<?php

declare(strict_types=1);

namespace App\Subscribers\Application;

use App\Subscribers\Domain\SubscriberId;
use Orbel\Application\View;

final readonly class SubscriberView extends View
{
    public function __construct(public SubscriberId $id, public string $secret) {}
}
