<?php

declare(strict_types=1);

namespace App\Sales\Domain;

use App\Sales\Application\SellBook;
use App\Sales\Domain\Prices\Price;
use DateTimeImmutable;
use DomainException;
use Orbel\Doctrine\Entities;
use Orbel\Http\HttpException;
use Override;
use PDO;
use Psr\Log\LoggerInterface;
use SplFileObject;

use const JSON_THROW_ON_ERROR;

final readonly class Sale
{
    public function __construct(private Price $price, private DateTimeImmutable $at) {}

    public function sold(PDO $pdo, Entities $entities, SellBook $use): void
    {
        throw new DomainException(\json_encode([], JSON_THROW_ON_ERROR));
    }

    #[Override]
    public function logged(LoggerInterface $logger, SplFileObject $file, HttpException $error): void {}
}
