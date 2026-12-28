<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Email;
use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\CountryCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testKeepsAGoodText(): void
    {
        self::assertSame('CI', new CountryCode('CI')->value);
    }

    public function testRefusesATextThatHasNotItsForm(): void
    {
        $this->expectExceptionObject(new Invalid('country_code_invalid', 'A country code has two capital letters.'));

        new CountryCode('Ivory Coast');
    }

    #[DataProvider('goodEmails')]
    public function testKeepsAGoodEmail(string $value): void
    {
        self::assertSame($value, new Email($value)->value);
    }

    /** @return iterable<string, array{string}> */
    public static function goodEmails(): iterable
    {
        yield 'simple' => ['ada@example.com'];
        yield 'with a tag' => ['ada+orders@mail.example.com'];
        yield 'as long as possible' => [self::emailOf(254)];
    }

    #[DataProvider('wrongEmails')]
    public function testRefusesAWrongEmail(string $value): void
    {
        $this->expectExceptionObject(new Invalid('invalid_email', 'An e-mail address is written as ada@example.com.'));

        new Email($value);
    }

    /** @return iterable<string, array{string}> */
    public static function wrongEmails(): iterable
    {
        yield 'empty' => [''];
        yield 'without a domain' => ['ada'];
        yield 'with a second line' => ["ada@example.com\nBcc: eve@example.com"];
        yield 'with a space after' => ['ada@example.com '];
        yield 'too long' => [self::emailOf(255)];
    }

    private static function emailOf(int $length): string
    {
        $end = '@' . str_repeat(str_repeat('a', 60) . '.', 3) . 'example.com';

        return str_pad('', $length - strlen($end), 'a') . $end;
    }
}
