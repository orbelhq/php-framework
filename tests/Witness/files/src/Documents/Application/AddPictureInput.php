<?php

declare(strict_types=1);

namespace Paperwork\Documents\Application;

use Orbel\Files\File;
use Orbel\Files\UploadedFile;

final class AddPictureInput
{
    private const array TYPES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
        'application/pdf',
    ];

    #[File(self::TYPES, maxMegabytes: 1)]
    public UploadedFile $file;

    public Outcome $outcome = Outcome::Done;
}
