<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Tests\Fixtures\TableFile;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Tests\Fixtures\ValidationErrors;
use Orbel\Validation\Rule;
use Orbel\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class LowercaseTest extends TestCase
{
    public function testTheValueIsKeptInLowercase(): void
    {
        $validator = new Validator(UnreadTables::get());
        $input = $validator->validate(['email' => 'Ada@OrbelHQ.com'], ['email' => 'required|email|lowercase']);

        self::assertSame(['email' => 'ada@orbelhq.com'], $input->all());
    }

    public function testUniqueSeesOneAddressWhateverItsCase(): void
    {
        $file = new TableFile([['email' => 'ada@orbelhq.com']]);
        $input = ['email' => 'ADA@orbelhq.com'];

        try {
            $errors = ValidationErrors::of(new Validator($file->tables()), $input, [
                'email' => 'email|lowercase|unique:users',
            ]);
        } finally {
            $file->remove();
        }

        self::assertSame(['email' => ['The email field is already taken.']], $errors);
    }

    public function testAFilterIsLoweredTooAndOtherValuesStayAsTheyAre(): void
    {
        $rules = ['email' => 'email|lowercase', 'name' => 'string'];

        self::assertSame(
            ['email' => 'éva@orbelhq.com', 'name' => 'Éva'],
            Rule::query(['email' => 'ÉVA@OrbelHQ.com', 'name' => 'Éva'], $rules),
        );
        $input = new Validator(UnreadTables::get())->validate(['tags' => ['X']], ['tags' => 'array|lowercase']);

        self::assertSame(['tags' => ['X']], $input->all());
    }
}
