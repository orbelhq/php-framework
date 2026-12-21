<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Data\JsonTable;
use Orbel\Data\Table;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Validation\Rule;
use Orbel\Validation\ValidationException;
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
        $file = sys_get_temp_dir() . '/orbel-lowercase-' . bin2hex(random_bytes(4)) . '.json';
        $table = new JsonTable($file);
        $table->insert(['email' => 'ada@orbelhq.com']);
        $validator = new Validator(static fn(string $name): Table => $table);

        try {
            $validator->validate(['email' => 'ADA@orbelhq.com'], ['email' => 'email|lowercase|unique:users']);
            self::fail('The same address in capitals should be taken.');
        } catch (ValidationException $error) {
            self::assertSame(['email' => ['The email field is already taken.']], $error->errors);
        } finally {
            unlink($file);
        }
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
