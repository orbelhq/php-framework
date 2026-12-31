<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Files\File;
use Orbel\Files\UploadedFile;

final class AddDocumentInput
{
    #[File(types: ['application/pdf', 'image/png'], maxMegabytes: 1)]
    public UploadedFile $file;

    public Outcome $outcome = Outcome::Done;
}
