<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Domain;

use Orbel\Domain\NotFoundException;
use Orbel\Domain\RefusedException;
use Orbel\Domain\TakenException;
use PHPUnit\Framework\TestCase;

/**
 * What a business rule says: its message is for the client, and it names no status.
 */
final class RefusalsTest extends TestCase
{
    public function testARefusalSaysWhyInTheWordsOfTheDomain(): void
    {
        self::assertSame('The order is closed.', new RefusedException('The order is closed.')->getMessage());
        self::assertSame('No order 7.', new NotFoundException('No order 7.')->getMessage());
    }

    public function testATakenValueNamesItsField(): void
    {
        $taken = new TakenException('email');

        self::assertSame(['email', 'The email field is already taken.'], [$taken->field, $taken->getMessage()]);
    }
}
