<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use Orbel\Observability\Logging\HiddenFields;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HiddenFieldsTest extends TestCase
{
    #[TestDox('Hides the field $name')]
    #[TestWith(['password'])]
    #[TestWith(['customer.phone'])]
    #[TestWith(['customerPhone'])]
    #[TestWith(['Contact-Email'])]
    #[TestWith(['customer phone'])]
    #[TestWith(['customer/phone'])]
    #[TestWith(['customer[phone]'])]
    #[TestWith(['password$'])]
    #[TestWith(['passWord'])]
    #[TestWith(['customerEMail'])]
    #[TestWith(['APIKey'])]
    #[TestWith(['card_number.last'])]
    #[TestWith(['birth_date'])]
    #[TestWith(['customer.birthDate'])]
    #[TestWith(['id'])]
    public function testHidesAPersonalOrSecretField(string $name): void
    {
        $hidden = new HiddenFields('birth_date, id');

        self::assertSame([$name => '[redacted]'], $hidden->hide([$name => 'v-7f3a']));
    }

    #[TestDox('Shows the field $name, which only looks like a hidden one')]
    #[TestWith(['shipping.id'])]
    #[TestWith(['receipt.count'])]
    #[TestWith(['tokenized'])]
    public function testShowsAFieldThatOnlyLooksLikeAHiddenOne(string $name): void
    {
        self::assertSame([$name => 'v-7f3a'], new HiddenFields()->hide([$name => 'v-7f3a']));
    }

    #[TestDox('Refuses $names as the name of a hidden field')]
    #[TestWith(['birth_date,'])]
    #[TestWith(['birth date'])]
    #[TestWith(['a|.*'])]
    public function testRefusesAHiddenNameThatIsNotOne(string $names): void
    {
        $this->expectExceptionMessage('LOG_HIDDEN_FIELDS');

        new HiddenFields($names);
    }
}
