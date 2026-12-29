<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Action\PageRequest;

final class SearchParcelsInput
{
    public PageRequest $page;
    public string $sender;
    public ?string $label = null;
}
