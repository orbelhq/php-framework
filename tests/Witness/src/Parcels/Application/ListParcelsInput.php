<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\PageRequest;
use Orbel\Validation\OneOf;
use Witness\Parcels\Domain\ParcelStatus;

final class ListParcelsInput
{
    public PageRequest $page;
    public string $sender;
    public ?ParcelStatus $status = null;
    #[OneOf('registeredAt', '-registeredAt', 'priority', '-priority', 'trackingNumber', 'label')]
    public string $sort = '-registeredAt';
}
