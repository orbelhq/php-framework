<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use InvalidArgumentException;
use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testItKeepsOnlyDeclaredFields(): void
    {
        $input = (new Validator())->validate(['name' => 'Ada', 'role' => 'admin'], ['name' => 'required|string']);

        self::assertSame(['name' => 'Ada'], $input->all());
        self::assertFalse($input->has('role'));
    }

    public function testOptionalFieldsMayBeAbsent(): void
    {
        self::assertSame([], (new Validator())->validate([], ['age' => 'integer|min:0'])->all());
    }

    public function testNullableAcceptsNull(): void
    {
        self::assertSame(
            ['bio' => null],
            (new Validator())->validate(['bio' => null], ['bio' => 'required|nullable|string'])->all(),
        );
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

        yield 'in' => [['name' => 'c'], 'in:a,b', 'The name field must be one of: a, b.'];

        yield 'max string' => [['name' => 'abcd'], 'max:3', 'The name field must be at most 3 characters.'];

        yield 'min number' => [['name' => 2], 'min:5', 'The name field must be at least 5.'];

        yield 'max array' => [['name' => [1, 2]], 'max:1', 'The name field must be at most 1 items.'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('invalidCases')]
    public function testItReportsEachFailingRule(array $data, string $rules, string $message): void
    {
        try {
            (new Validator())->validate($data, ['name' => $rules]);
            self::fail('Validation should fail.');
        } catch (ValidationException $error) {
            self::assertSame(['name' => [$message]], $error->errors());
            self::assertSame(422, $error->status());
        }
    }

    public function testUnknownRulesFailFast(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Validator())->validate([], ['name' => 'required|uuidv9']);
    }
}
