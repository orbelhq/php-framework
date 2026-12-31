<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation;

use Orbel\Application\ActionMethod;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\BookId;
use Orbel\Tests\Routing\Library\MarkChapter;
use Orbel\Tests\Routing\Library\MarkChapterInput;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\NamedArguments;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Sender;
use PHPUnit\Framework\TestCase;

final class NamedArgumentsTest extends TestCase
{
    public function testGivesEachFieldToTheParameterThatHasItsName(): void
    {
        $arguments = $this->of(MarkChapter::class, Sender::Caller);

        $given = $arguments->read(['bookId' => 'b 1', 'chapter' => 2, 'note' => 'Good'], new FieldPath(new Faults()));

        $input = new MarkChapterInput();
        [$input->chapter, $input->note] = [2, 'Good'];
        self::assertEquals([new BookId('b 1'), $input], $given);
    }

    public function testFindsTheParameterOfAFieldThatAWebhookWritesInSnakeCase(): void
    {
        $arguments = $this->of(MarkChapter::class, Sender::Webhook);

        $given = $arguments->read(['book_id' => 'b 1', 'chapter' => 2, 'note' => 'Good'], new FieldPath(new Faults()));

        self::assertContainsEquals(new BookId('b 1'), $given);
    }

    public function testNamesTheFieldThatIsMissing(): void
    {
        $faults = new Faults();

        $this->of(AddBook::class, Sender::Webhook)->read([], new FieldPath($faults));

        self::assertSame(['title'], array_column($faults->all, 'field'));
    }

    /** @param class-string $action */
    private function of(string $action, Sender $sender): NamedArguments
    {
        return NamedArguments::of(ActionMethod::of($action, 'run'), new TypeReader(sender: $sender));
    }
}
