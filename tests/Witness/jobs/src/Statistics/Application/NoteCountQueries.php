<?php

declare(strict_types=1);

namespace Printshop\Statistics\Application;

use Orbel\Application\Caller;
use Printshop\Statistics\Domain\NoteCountId;

interface NoteCountQueries
{
    public function getCount(Caller $caller, NoteCountId $orderId): NoteCountView;
}
