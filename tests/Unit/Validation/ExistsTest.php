<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Orbel\Data\JsonTable;
use Orbel\Data\Table;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Tests\Fixtures\ValidationErrors;
use Orbel\Validation\Rule;
use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExistsTest extends TestCase
{
    private string $file;

    private Validator $validator;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-exists-' . bin2hex(random_bytes(4)) . '.json';
        $venues = new JsonTable($this->file);
        $venues->insert(['name' => 'Hall']);
        $this->validator = new Validator(static fn(string $name): Table => $venues);
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->file);
        unlink($this->file . '.lock');
    }

    public function testAnIdBelowOneIsRefusedWithoutReadingTheTable(): void
    {
        $validator = new Validator(UnreadTables::get());

        self::assertSame(
            ['venue_id' => ['The venue_id field must be the id of a row of venues.']],
            ValidationErrors::of($validator, ['venue_id' => 0], ['venue_id' => 'integer|exists:venues']),
        );
    }

    public function testTheIdOfAStoredRowPasses(): void
    {
        $input = $this->validator->validate(['venue_id' => 1], ['venue_id' => 'required|integer|exists:venues']);

        self::assertSame(['venue_id' => 1], $input->all());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missing(): array
    {
        return ['an unknown id' => [2], 'zero' => [0], 'a negative id' => [-1], 'a text' => ['1']];
    }

    #[DataProvider('missing')]
    public function testAValueThatIsNotTheIdOfAStoredRowIsRefused(mixed $value): void
    {
        $this->expectExceptionObject(new ValidationException([
            'venue_id' => ['The venue_id field must be the id of a row of venues.'],
        ]));

        $this->validator->validate(['venue_id' => $value], ['venue_id' => 'exists:venues']);
    }

    public function testTheStorageIsNotAskedWhenAnotherRuleFails(): void
    {
        try {
            $this->validator->validate(['venue_id' => 'x'], ['venue_id' => 'integer|exists:venues']);
            self::fail('A text is not an integer.');
        } catch (ValidationException $error) {
            self::assertSame(['venue_id' => ['The venue_id field must be an integer.']], $error->errors);
        }
    }

    public function testTheErrorsFollowTheOrderOfTheRules(): void
    {
        $errors = ValidationErrors::of(
            $this->validator,
            ['name' => 1, 'venue_id' => 2, 'code' => 3],
            ['venue_id' => 'exists:venues', 'name' => 'string', 'code' => 'string|unique:venues'],
        );

        self::assertSame(['venue_id', 'name', 'code'], array_keys($errors));
    }

    public function testAListFilterDoesNotCheckIt(): void
    {
        self::assertSame('integer', Rule::filters(['venue_id' => 'required|integer|exists:venues'])['venue_id']);
    }
}
