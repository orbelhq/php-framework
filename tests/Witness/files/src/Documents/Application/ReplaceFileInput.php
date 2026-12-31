<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Files\File;
use Orbel\Files\UploadedFile;

final class ReplaceFileInput
{
    #[File(types: ['application/pdf', 'image/png'], maxMegabytes: 1)]
    public ?UploadedFile $file = null;

    public Outcome $outcome = Outcome::Done;
}
