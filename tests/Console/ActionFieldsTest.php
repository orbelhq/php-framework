<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use Orbel\Console\ActionFields;
use Orbel\Decimal\Decimal;
use Orbel\Tests\Persistence\Warehouse\CrateId;
use Orbel\Tests\Persistence\Warehouse\Label;
use Orbel\Tests\Routing\Depot\AddCrate;
use Orbel\Tests\Routing\Depot\AddCrateInput;
use Orbel\Tests\Routing\Depot\RelabelCrate;
use Orbel\Tests\Routing\Depot\RemoveCrate;
use Orbel\Tests\Routing\Library\LoanPeriodInput;
use Orbel\Tests\Routing\Library\OldLoans;
use Orbel\Tests\Routing\Library\PriceBook;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionFieldsTest extends TestCase
{
    private const string CRATE = '0198c5c4-3f8e-7d4a-9b1e-2f6d8a7c5b3e';

    public function testGiveEachValueItsType(): void
    {
        $id = 'crateId=' . self::CRATE;

        $received = self::read(RelabelCrate::class, 'label=Books = toys', $id, 'fails=true', 'kilograms=12.50');

        self::assertEquals([
            new CrateId(self::CRATE),
            new AddCrateInput(new Label('Books = toys'), true, new Decimal('12.50')),
        ], $received);
    }

    /** @param class-string $action */
    #[TestWith([RelabelCrate::class, 'label: is required', 'crateId=' . self::CRATE], 'a missing field of the input')]
    #[TestWith([RemoveCrate::class, 'crateId: is required'], 'a missing value')]
    #[TestWith([RemoveCrate::class, 'colour: is not known', 'crateId=' . self::CRATE, 'colour=blue'], 'without input')]
    #[TestWith([AddCrate::class, 'colour: is not known', 'label=Books', 'colour=blue'], 'an unknown field')]
    #[TestWith([AddCrate::class, 'fails: must be', 'label=Books', 'fails=maybe'], 'a wrong type')]
    #[TestWith([AddCrate::class, '"Books" is not a field', 'Books'], 'a value without its name')]
    #[TestWith([AddCrate::class, '"=Books" is not a field', '=Books'], 'an empty name')]
    #[TestWith([AddCrate::class, 'label is written twice', 'label=Books', 'label=Toys'], 'a field written twice')]
    public function testRefuse(string $action, string $sentence, string ...$words): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($sentence);

        self::read($action, ...$words);
    }

    public function testSayAllThatIsWrongAtOnce(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("crateId: is required\nlabel: is required");

        self::read(RelabelCrate::class);
    }

    /** A refusal of the whole input names no field. */
    public function testSayTheRefusalOfTheWholeInput(): void
    {
        $action = new class {
            public function run(Caller $caller, LoanPeriodInput $input): void {}
        };
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\AA loan ends after it starts\.\z/');

        self::read($action::class, 'startsAt=2', 'endsAt=1');
    }

    #[TestWith(['limit=50', 50], 'the most')]
    #[TestWith(['limit=51', null], 'one too many')]
    public function testLimitAPage(string $word, ?int $limit): void
    {
        if ($limit === null) {
            $this->expectExceptionMessage('limit: must be between 1 and 50');
        }

        self::assertEquals([new PageRequest(50)], self::read(OldLoans::class, $word));
    }

    public function testRefuseAnActionThatOnlyAJsonBodyCanFill(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Only a JSON body holds them');

        self::read(PriceBook::class, 'price=12');
    }

    /**
     * @param class-string $action
     * @return list<mixed>
     */
    private static function read(string $action, string ...$words): array
    {
        $sent = ActionFields::sent(array_values($words));

        return ActionFields::of(ActionMethod::of($action, 'run'), maxPage: 50)->read($sent);
    }
}
