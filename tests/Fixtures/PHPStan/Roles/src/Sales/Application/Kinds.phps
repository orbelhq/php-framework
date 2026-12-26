<?php

declare(strict_types=1);

namespace App\Sales\Application;

use App\Sales\Infrastructure\SqlSales;
use Illuminate\Database\Eloquent\Model;
use Orbel\Data\Tables;

enum Kind
{
    case One;

    public static function of(Tables $tables): void {}
}

trait Opens
{
    private SqlSales $sales;
}

interface Port
{
    public function model(): Model;
}

function opened(Tables $tables): void {}

$anonymous = new class {
    public Tables $tables;
};
