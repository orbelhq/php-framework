<?php

declare(strict_types=1);

namespace Bookshop\Orders\Domain;

interface PaymentGateway
{
    public function pay(string $title): void;
}
