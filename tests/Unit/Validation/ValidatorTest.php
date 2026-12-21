<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use InvalidArgumentException;
use Orbel\Data\JsonTable;
use Orbel\Data\Table;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Validation\Rule;
use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testItKeepsOnlyDeclaredFields(): void
    {
        $validator = new Validator(UnreadTables::get());
        $input = $validator->validate(['name' => 'Ada', 'role' => 'admin'], ['name' => 'required|string']);

        self::assertSame(['name' => 'Ada'], $input->all());
        self::assertFalse($input->has('role'));
    }

    public function testOptionalFieldsMayBeAbsent(): void
    {
        self::assertSame([], new Validator(UnreadTables::get())->validate([], ['age' => 'integer|min:0'])->all());
    }

    public function testNullableAcceptsNull(): void
    {
        self::assertSame(
            ['bio' => null],
            new Validator(UnreadTables::get())->validate(['bio' => null], ['bio' => 'required|nullable|string'])->all(),
        );
    }

    public function testAnOptionalStringMayBeEmptied(): void
    {
        $validator = new Validator(UnreadTables::get());

        self::assertSame(['bio' => ''], $validator->validate(['bio' => ''], ['bio' => 'string|max:80'])->all());
        self::assertSame(['bio' => null], $validator->validate(['bio' => null], ['bio' => 'nullable|email'])->all());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidCases(): iterable
    {
        yield 'string' => [['name' => 12], 'string', 'The name field must be a string.'];

        yield 'integer' => [['name' => '12'], 'integer', 'The name field must be an integer.'];

        yield 'numeric' => [['name' => '1.5'], 'numeric', 'The name field must be a number.'];

        yield 'boolean' => [['name' => 1], 'boolean', 'The name field must be a boolean.'];

        yield 'array' => [['name' => 'x'], 'array', 'The name field must be an array.'];

        yield 'email' => [['name' => 'nope'], 'email', 'The name field must be a valid email address.'];

        yield 'url' => [['name' => 'ftp://x.io'], 'url', 'The name field must be a valid http or https URL.'];

        yield 'date' => [['name' => '2026-02-30'], 'date', 'The name field must be a date such as 2026-12-31.'];

        $datetime = 'The name field must be a date and time such as 2026-12-31T20:00:00Z.';

        foreach (['text', '2026-12-31', '2026-02-30T10:00:00Z', '2026-12-31T24:00:00Z', '2026-12-31T20:00:00',
            '2026-12-31T20:00:00+25:00', '2026-12-31 20:00:00Z', "2026-12-31T20:00:00Z\n"] as $value) {
            yield 'datetime ' . $value => [['name' => $value], 'datetime', $datetime];
        }

        yield 'uuid' => [['name' => '123'], 'uuid', 'The name field must be a UUID.'];

        yield 'in' => [['name' => 'c'], 'in:a,b', 'The name field must be one of: a, b.'];

        yield 'max string' => [['name' => 'abcd'], 'max:3', 'The name field must be at most 3 characters.'];

        yield 'min number' => [['name' => 2], 'min:5', 'The name field must be at least 5.'];

        yield 'max array' => [['name' => [1, 2]], 'max:1', 'The name field must be at most 1 items.'];

        yield 'null without nullable' => [['name' => null], 'string|max:80', 'The name field must not be null.'];

        yield 'empty email' => [['name' => ''], 'email', 'The name field must be a valid email address.'];

        yield 'empty choice' => [['name' => ''], 'in:a,b', 'The name field must be one of: a, b.'];

        yield 'a boolean is no listed number' => [['name' => true], 'in:1,2', 'The name field must be one of: 1, 2.'];

        yield 'an unlisted number' => [['name' => 3], 'integer|in:1,2', 'The name field must be one of: 1, 2.'];

        yield 'infinite number' => [['name' => INF], 'numeric', 'The name field must be a number.'];

        yield 'text as a file' => [['name' => 'photo.png'], 'file', 'The name field must be an uploaded file.'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidCases')]
    public function testItReportsEachFailingRule(array $data, string $rules, string $message): void
    {
        try {
            new Validator(UnreadTables::get())->validate($data, ['name' => $rules]);
            self::fail('Validation should fail.');
        } catch (ValidationException $error) {
            self::assertSame(['name' => [$message]], $error->errors);
            self::assertSame(422, $error->status);
        }
    }

    public function testInListsANumberWrittenAsItsText(): void
    {
        $validator = new Validator(UnreadTables::get());
        $rules = ['level' => 'integer|in:1,2'];

        self::assertSame(['level' => 2], $validator->validate(['level' => 2], $rules)->all());
        self::assertSame(['level' => '2'], $validator->validate(['level' => '2'], ['level' => 'in:1,2'])->all());
    }

    public function testASizeRuleIgnoresAValueWithoutSize(): void
    {
        $validator = new Validator(UnreadTables::get());

        self::assertSame(['name' => true], $validator->validate(['name' => true], ['name' => 'max:3'])->all());
    }

    public function testUniquePassesWhenNoRowHasTheValue(): void
    {
        $file = sys_get_temp_dir() . '/orbel-users-' . bin2hex(random_bytes(4)) . '.json';
        $validator = new Validator(static fn(string $name): Table => new JsonTable($file));
        $data = ['email' => 'ada@orbelhq.com'];

        self::assertSame($data, $validator->validate($data, ['email' => 'unique:users'])->all());
        self::assertFileDoesNotExist($file);
    }

    public function testFormatsAcceptValidValues(): void
    {
        $data = [
            'site' => 'https://orbelhq.com', 'day' => '2026-12-31',
            'key' => '0b6c4a7e-3f1d-4c2a-9e8b-1a2b3c4d5e6f',
            'at' => '2026-12-31T20:00:00Z', 'local' => '2026-12-31t23:59:59.123456+01:30',
        ];
        $rules = ['site' => 'url', 'day' => 'date', 'key' => 'uuid', 'at' => 'datetime', 'local' => 'datetime'];

        self::assertSame($data, new Validator(UnreadTables::get())->validate($data, $rules)->all());
    }

    public function testQueryStringsGetTheTypesOfTheirRules(): void
    {
        $query = ['id' => '3', 'price' => '9.5', 'active' => 'true', 'name' => '12', 'page' => '2'];
        $rules = ['id' => 'integer', 'price' => 'numeric', 'active' => 'boolean', 'name' => 'string'];

        self::assertSame(
            ['id' => 3, 'price' => 9.5, 'active' => true, 'name' => '12', 'page' => '2'],
            Rule::query($query, $rules),
        );
        self::assertSame(['id' => 'x'], Rule::query(['id' => 'x'], $rules));
    }

    public function testAListFiltersOnEachFieldAndSortsOnThemOrTheId(): void
    {
        self::assertSame(
            ['name' => 'string|max:80', 'email' => 'email', 'sort' => 'in:id,name,email,-id,-name,-email'],
            Rule::filters(['name' => 'required|string|max:80', 'email' => 'unique:users|email']),
        );
    }

    public function testUniqueRefusesAValueAnotherRowHas(): void
    {
        $file = sys_get_temp_dir() . '/orbel-unique-' . bin2hex(random_bytes(4)) . '.json';
        $table = new JsonTable($file);
        $table->insert(['email' => 'ada@orbelhq.com']);
        $validator = new Validator(static fn(string $name): Table => $table);
        $rules = ['email' => 'required|email|unique:users'];

        $bob = ['email' => 'bob@orbelhq.com'];
        $ada = ['email' => 'ada@orbelhq.com'];

        self::assertSame($bob, $validator->validate($bob, $rules)->all());
        self::assertSame($ada, $validator->validate($ada, $rules, 1)->all(), 'The row being updated keeps its value.');

        try {
            $validator->validate(['email' => 'ada@orbelhq.com'], $rules, 2);
            self::fail('A taken email should be refused.');
        } catch (ValidationException $error) {
            self::assertSame(['email' => ['The email field is already taken.']], $error->errors);
        } finally {
            unlink($file);
        }
    }

    public function testUniqueNeverAsksTheStorageAboutAnArrayOrAValueThatFailedItsOtherRules(): void
    {
        $asked = [];
        $validator = new Validator(static function (string $name) use (&$asked): Table {
            $asked[] = $name;

            return new JsonTable(sys_get_temp_dir() . '/orbel-unique-' . bin2hex(random_bytes(4)) . '.json');
        });
        $errors = static function (array $data, string $rules) use ($validator): array {
            try {
                $validator->validate($data, ['email' => $rules]);

                return [];
            } catch (ValidationException $error) {
                return $error->errors;
            }
        };

        self::assertSame(
            ['email' => ['The email field must be a string or a number.']],
            $errors(['email' => ['ada@orbelhq.com']], 'required|unique:users'),
        );
        self::assertSame(
            ['email' => ['The email field must be a valid email address.']],
            $errors(['email' => 'not an email'], 'required|email|unique:users'),
        );
        self::assertSame([], $asked);
    }

    public function testUnknownRulesFailFast(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Validator(UnreadTables::get())->validate([], ['name' => 'required|uuidv9']);
    }
}
