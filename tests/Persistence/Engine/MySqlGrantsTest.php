<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\MySqlGrants;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MySqlGrantsTest extends TestCase
{
    #[TestDox('Sees the right to delete a table of shop_1 in: $grant')]
    #[TestWith(['GRANT SELECT, DROP, ALTER ON *.* TO `root`@`%` WITH GRANT OPTION'])]
    #[TestWith(['GRANT ALL PRIVILEGES ON `shop_1`.* TO `api`@`%`'])]
    #[TestWith(['GRANT ALL PRIVILEGES ON `shop\\_%`.* TO `api`@`%`'])]
    #[TestWith(['GRANT SELECT, DROP ON `shop_1`.`orders` TO `api`@`%`'])]
    public function testSeesTheRightToDeleteATable(string $grant): void
    {
        self::assertTrue(MySqlGrants::canDropTables(['GRANT USAGE ON *.* TO `api`@`%`', $grant], 'shop_1'));
    }

    #[TestDox('Sees no right to delete a table of shop_1 in: $grant')]
    #[TestWith(['GRANT SELECT, INSERT, UPDATE, DELETE ON `shop_1`.* TO `api`@`%`'])]
    #[TestWith(['GRANT ALL PRIVILEGES ON `blog`.* TO `api`@`%`'])]
    #[TestWith(['GRANT ALL PRIVILEGES ON `shop\\_2`.* TO `api`@`%`'])]
    #[TestWith(['GRANT CREATE ROLE, DROP ROLE ON *.* TO `api`@`%`'])]
    #[TestWith(['GRANT `owner`@`%` TO `api`@`%`'])]
    public function testSeesNothingInTheOtherRights(string $grant): void
    {
        self::assertFalse(MySqlGrants::canDropTables([$grant], 'shop_1'));
    }
}
