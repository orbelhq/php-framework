<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Doctrine\Entities;
use Orbel\Data\Page;
use Orbel\Http\HttpException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

final readonly class OrderService
{
    public function __construct(private Entities $entities) {}

    public function list(CreateParams $params, UploadedFileInterface $file, ServerRequestInterface $request): Page
    {
        throw new HttpException(400);
    }

    public function find(int $id): OrderResponse {}
}
