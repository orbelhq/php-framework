<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Statement;

use LogicException;
use Orbel\Persistence\Statement\OrderByClause;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OrderByClauseTest extends TestCase
{
    #[TestWith(['FROM crates', 'id DESC'], 'the last created first, without an order')]
    #[TestWith(['FROM crates ORDER BY id', 'id ASC'], 'the identifier, once')]
    #[TestWith(['FROM crates ORDER BY label', 'label ASC, id ASC'], 'a column')]
    #[TestWith(['FROM crates ORDER BY label desc', 'label DESC, id DESC'], 'a column, from its end')]
    #[TestWith(["FROM crates\nORDER\n  BY label", 'label ASC, id ASC'], 'on several lines')]
    public function testAddsTheIdentifierToTheOrder(string $sql, string $order): void
    {
        self::assertSame($order, OrderByClause::in($sql)->sql());
    }

    #[TestWith(['FROM crates ORDER BY label, state'], 'two columns')]
    #[TestWith(['FROM crates ORDER BY lower(label)'], 'a calculation')]
    #[TestWith(['FROM crates ORDER BY label LIMIT 3'], 'a limit')]
    public function testRefusesAnOrderThatAPageCannotFollow(string $sql): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('a page follows one column of its SELECT');

        OrderByClause::in($sql);
    }
}
