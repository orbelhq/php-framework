<?php

declare(strict_types=1);

namespace Shop\Users\Infrastructure;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

interface Http
{
    /** An uploaded file goes down to the storage; a request and a response never do. */
    public function answer(ServerRequestInterface $request, UploadedFileInterface $photo): ResponseInterface;
}
