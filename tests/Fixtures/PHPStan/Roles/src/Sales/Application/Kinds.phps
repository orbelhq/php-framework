<?php

declare(strict_types=1);

namespace App\Sales\Application;

use App\Sales\Infrastructure\SqlSales;
use Illuminate\Database\Eloquent\Model;
use Orbel\Doctrine\Entities;

enum Kind
{
    case One;

    public static function of(Entities $entities): void {}
}

trait Opens
{
    private SqlSales $sales;
}

interface Port
{
    public function model(): Model;
}

function opened(Entities $entities): void {}

$anonymous = new class {
    public Entities $entities;
};
