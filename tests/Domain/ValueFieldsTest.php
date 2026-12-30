<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain;

use LogicException;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use PHPUnit\Framework\TestCase;

final class ValueFieldsTest extends TestCase
{
    public function testRefusesAValueThatNothingReadAtTheStart(): void
    {
        $value = new readonly class ('AB12') extends ValueObject {
            public function __construct(public string $code) {}
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('did not read it at the start. Write it there (I5).');

        ValueFields::of($value);
    }
}
