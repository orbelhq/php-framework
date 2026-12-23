<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Avatars;

use Orbel\Validation\Image;
use Orbel\Validation\Max;
use Orbel\Validation\Params;
use Psr\Http\Message\UploadedFileInterface;

final class AvatarParams extends Params
{
    #[Image, Max(100)]
    public UploadedFileInterface $photo;

    public string $title = '';

    public int $rank = 0;
}
