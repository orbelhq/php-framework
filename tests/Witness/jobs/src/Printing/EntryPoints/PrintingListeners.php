<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Printshop\Printing\Application\PrintNote;

Listen::to('OrderNoteAdded', PrintNote::class)->timeout('6 seconds');
