<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Action\Paging;

final class SearchParcelsInput
{
    public Paging $page;
    public string $sender;
    public ?string $label = null;
}
