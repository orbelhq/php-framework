<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\ActionSignature;
use Orbel\Application\Caller;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookInput;
use Orbel\Tests\Routing\Library\BookQueries;
use Orbel\Tests\Routing\Library\MarkChapter;
use Orbel\Tests\Routing\Library\PriceBook;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActionSignatureTest extends TestCase
{
    /** @param class-string $action */
    #[TestWith(['/v1/loans/{loanId}', BookQueries::class, 'listLoans'], 'a value that nobody receives')]
    #[TestWith(['/v1/{chapter}/{bookId}', BookQueries::class, 'getBook'], 'values in another order')]
    #[TestWith(['/v1/{chapter}/{bookId}', MarkChapter::class, 'run'], 'the first value in the input')]
    #[TestWith(['/v1/{title}', AddBook::class, 'run'], 'the only value in the input')]
    public function testRefusesAnActionThatDoesNotReceiveItsAddress(string $path, string $action, string $method): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E2)');

        ActionSignature::of(ActionMethod::of($action, $method), $path);
    }

    /** The checks of this core refuse four parameters, so the action is written here. */
    public function testRefusesTheSecondValueBesideAnInput(): void
    {
        $parameters = '\\' . Caller::class . ' $caller, int $bookId, int $chapter, \\' . BookInput::class . ' $input';
        $file = (string) tempnam(sys_get_temp_dir(), 'orbel');
        $action = basename($file);
        file_put_contents($file, "<?php final class {$action} { public function run({$parameters}): void {} }");
        require $file;
        self::assertTrue(class_exists($action));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the second one a field of its input (E2)');

        ActionSignature::of(ActionMethod::of($action, 'run'), '/v1/books/{bookId}/chapters/{chapter}');
    }

    public function testNamesTheValuesAndTheInputOfAnActionWithoutAnAddress(): void
    {
        $signature = ActionSignature::withoutAddress(ActionMethod::of(MarkChapter::class, 'run'));

        self::assertSame(['bookId'], array_keys($signature->address));
        self::assertTrue($signature->hasInput());
    }

    public function testRefusesAParameterThatIsNotInTheAddress(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(E6)');

        ActionSignature::of(ActionMethod::of(BookQueries::class, 'getBook'), '/v1/books/{bookId}');
    }

    public function testKnowsWhichValuesOfTheAddressAreInTheInput(): void
    {
        $call = ActionMethod::of(MarkChapter::class, 'run');

        self::assertSame(['chapter'], ActionSignature::of($call, '/v1/{bookId}/{chapter}')->namesInInput());
    }

    public function testNamesTheFieldsThatHoldOneValue(): void
    {
        $call = ActionMethod::of(MarkChapter::class, 'run');

        $names = ActionSignature::of($call, '/v1/{bookId}/{chapter}')->namesOfOneValue();

        self::assertSame(['bookId', 'chapter', 'note'], $names);
    }

    public function testNamesAValueOnlyWhenItHasOneField(): void
    {
        $call = ActionMethod::of(PriceBook::class, 'run');

        self::assertSame(['shelf'], ActionSignature::of($call, '/v1/books')->namesOfOneValue());
    }
}
