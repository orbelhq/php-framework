<?php

declare(strict_types=1);

namespace Orbel\Files;

/** @internal */
final readonly class ReceivedFile
{
    public function __construct(public UploadedFile $file, public TemporaryFile $content) {}
}
