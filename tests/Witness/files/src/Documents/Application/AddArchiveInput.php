<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Files\File;
use Orbel\Files\UploadedFile;

final class AddArchiveInput
{
    #[File(types: ['application/zip'])]
    public UploadedFile $file;

    public Outcome $outcome = Outcome::Done;
}
