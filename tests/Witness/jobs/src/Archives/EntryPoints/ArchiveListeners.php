<?php

declare(strict_types=1);

use Orbel\Jobs\Listen;
use Printshop\Archives\Application\ArchiveNote;

Listen::to('OrderNoteAdded', ArchiveNote::class);
