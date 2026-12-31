<?php

declare(strict_types=1);

namespace Market\Subscribers\Application;

use Market\Subscribers\Domain\SubscriberId;
use Orbel\Application\View;

final readonly class SubscriberView extends View
{
    public function __construct(public SubscriberId $id, public bool $isActive) {}
}
