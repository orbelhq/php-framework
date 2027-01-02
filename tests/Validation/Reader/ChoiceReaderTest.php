<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Reader;

use Orbel\Tests\Validation\Visits\VisitFloor;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ChoiceReader;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ChoiceReaderTest extends TestCase
{
    #[TestWith(['1', 'wrong_type', 'must be a whole number'], 'a text')]
    #[TestWith([null, 'wrong_type', 'must be a whole number'], 'null')]
    #[TestWith([2, 'unknown_choice', 'must be one of: 0, 1'], 'a number that is not there')]
    public function testSaysWhatIsWrongAmongNumbers(int|string|null $sent, string $code, string $message): void
    {
        self::assertSame([$code, $message], self::refusal(new ChoiceReader(VisitFloor::cases()), $sent));
    }

    #[TestWith([5, 'wrong_type', 'must be a text'], 'a number')]
    #[TestWith([null, 'wrong_type', 'must be a text'], 'null')]
    #[TestWith(['de', 'unknown_choice', 'must be one of: en, fr'], 'a text that is not there')]
    public function testSaysWhatIsWrongAmongTexts(int|string|null $sent, string $code, string $message): void
    {
        self::assertSame([$code, $message], self::refusal(new ChoiceReader(['en', 'fr']), $sent));
    }

    /** @return array{?string, ?string} its code and its message */
    private static function refusal(ChoiceReader $reader, int|string|null $sent): array
    {
        $faults = new Faults();
        $reader->read($sent, new FieldPath($faults));

        return [$faults->all[0]->code ?? null, $faults->all[0]->message ?? null];
    }
}
