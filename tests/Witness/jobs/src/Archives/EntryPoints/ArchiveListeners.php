<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Printshop\Archives\Application\ArchiveNote;

Listen::to('OrderNoteAdded', ArchiveNote::class)->timeout('6 seconds')->concurrency(3);
