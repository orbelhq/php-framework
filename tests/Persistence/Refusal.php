<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence;

use PDOException;

final class Refusal extends PDOException
{
    public static function ofMySql(int $number): self
    {
        $refusal = new self('It failed.');
        $refusal->errorInfo = ['HY000', $number, 'It failed.'];

        return $refusal;
    }

    public static function ofPostgreSql(string $state): self
    {
        $refusal = new self('It failed.');
        $refusal->code = $state;

        return $refusal;
    }
}
