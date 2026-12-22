<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use Orbel\Tests\Fixtures\TableFile;
use Orbel\Tests\Fixtures\UnreadTables;
use Orbel\Tests\Fixtures\ValidationErrors;
use Orbel\Validation\Rule;
use Orbel\Validation\ValidationException;
use Orbel\Validation\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The edges of each rule: the limit itself, the unit of a size, the start of a format.
 */
final class RuleLimitsTest extends TestCase
{
    public function testMinAndMaxAcceptTheLimitItself(): void
    {
        $input = ['name' => 'Ada', 'age' => 18, 'score' => 10.0, 'tags' => ['a', 'b'], 'city' => 'Pécs'];
        $rules = [
            'name' => 'min:3|max:3', 'age' => 'integer|min:18', 'score' => 'numeric|max:10', 'tags' => 'max:2',
            'city' => 'max:4',
        ];

        self::assertSame($input, new Validator(UnreadTables::get())->validate($input, $rules)->all());
    }

    public function testALimitThatIsMissingOrNoNumberIsZero(): void
    {
        self::assertSame([], $this->errors(['name' => ''], 'max'));
        self::assertSame(
            ['name' => ['The name field must be at most 0 characters.']],
            $this->errors(['name' => 'a'], 'max'),
        );
        self::assertSame(
            ['name' => ['The name field must be at most ten characters.']],
            $this->errors(['name' => 'a'], 'max:ten'),
        );
    }

    public function testARequiredFieldThatIsMissingIsRequiredEvenWhenNullable(): void
    {
        self::assertSame(
            ['name' => ['The name field is required.']],
            ValidationErrors::of(new Validator(UnreadTables::get()), [], ['name' => 'required|nullable']),
        );
    }

    public function testAFileOfUnknownSizeWeighsNothing(): void
    {
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getSize')->willReturn(null);

        self::assertNull(Rule::parse('max:0')[0]->check($file));
        self::assertNotNull(Rule::parse('min:1')[0]->check($file));
    }

    public function testAFloatIsMeasuredByItsValue(): void
    {
        self::assertSame(
            ['score' => ['The score field must be at most 10.']],
            $this->errors(['score' => 10.5], 'max:10'),
        );
    }

    public function testAFileIsMeasuredInStartedKilobytes(): void
    {
        self::assertSame([], $this->errors(['photo' => self::file(1024)], 'file|max:1'));
        self::assertSame(
            ['photo' => ['The photo field must be at most 1 KB.']],
            $this->errors(['photo' => self::file(1025)], 'file|max:1'),
        );
        self::assertSame(
            ['photo' => ['The photo field must be at most 1 KB.']],
            $this->errors(['photo' => self::file(1500)], 'file|max:1'),
        );
    }

    public function testANumberRuleTakesAnInteger(): void
    {
        self::assertSame([], $this->errors(['price' => 5], 'numeric'));
    }

    public function testAURLStartsWithItsScheme(): void
    {
        self::assertSame([], $this->errors(['site' => 'HTTPS://ORBELHQ.COM'], 'url'));
        self::assertSame(
            ['site' => ['The site field must be a valid http or https URL.']],
            $this->errors(['site' => 'javascript://https://orbelhq.com'], 'url'),
        );
    }

    public function testARuleReadsItsArgumentsAfterTheFirstColon(): void
    {
        self::assertSame([], $this->errors(['time' => '10:30'], 'string| in:10:30,11:00 '));
    }

    public function testEveryFailingRuleHasItsMessage(): void
    {
        self::assertSame(
            ['name' => [
                'The name field must be at least 5 characters.',
                'The name field must be a valid email address.',
            ]],
            $this->errors(['name' => 'ab'], 'string|min:5|email'),
        );
    }

    /**
     * @param array<string, mixed> $values
     */
    #[TestWith([['price' => 'a'], 'numeric|min:1.5', 'The price field must be a number.'])]
    #[TestWith([['price' => [1]], 'integer|min:3', 'The price field must be an integer.'])]
    #[TestWith([['price' => 12345], 'string|max:3', 'The price field must be a string.'])]
    #[TestWith([['price' => 'abc'], 'array|max:1', 'The price field must be an array.'])]
    #[TestWith([['price' => 'abc'], 'boolean|max:1', 'The price field must be a boolean.'])]
    #[TestWith([['price' => 'abcdef'], 'file|max:1', 'The price field must be an uploaded file.'])]
    #[TestWith([['price' => 12345], 'email|max:80', 'The price field must be a valid email address.'])]
    #[TestWith([['price' => 5], 'url|max:2', 'The price field must be a valid http or https URL.'])]
    #[TestWith([['at' => 5], 'datetime|max:2', 'The at field must be a date and time such as 2026-12-31T20:00:00Z.'])]
    #[TestWith([['price' => 5], 'uuid|max:2', 'The price field must be a UUID.'])]
    #[TestWith([['price' => [1, 2, 3]], 'date|max:2', 'The price field must be a date such as 2026-12-31.'])]
    #[TestWith([['price' => 1], 'numeric|min:1.5', 'The price field must be at least 1.5.'])]
    #[TestWith([['price' => 'ab'], 'min:5', 'The price field must be at least 5 characters.'])]
    public function testASizeIsMeasuredOnlyOnAValueOfItsType(array $values, string $rules, string $message): void
    {
        self::assertSame([(string) array_key_first($values) => [$message]], $this->errors($values, $rules));
    }

    public function testAFileThatIsNoImageHasNoSizeMessage(): void
    {
        self::assertSame(
            ['photo' => ['The photo field must be a JPEG, PNG, GIF or WebP image.']],
            $this->errors(['photo' => self::file(2048)], 'image|max:1'),
        );
    }

    public function testAQueryKeepsTheTextItsRulesDoNotRead(): void
    {
        self::assertSame(
            ['id' => 'a12', 'name' => 'true'],
            Rule::query(['id' => 'a12', 'name' => 'true'], ['id' => 'integer', 'name' => 'string']),
        );
    }

    public function testAQueryIntegerFitsIn64Bits(): void
    {
        $query = ['big' => str_repeat('9', 20), 'padded' => '-007', 'min' => (string) PHP_INT_MIN];
        $query += ['zero' => '-00', 'e' => '1e3', 's' => ' 5'];
        $rules = array_fill_keys(array_keys($query), 'integer');

        $read = ['big' => str_repeat('9', 20), 'padded' => -7, 'min' => PHP_INT_MIN, 'zero' => 0];

        self::assertSame($read + ['e' => '1e3', 's' => ' 5'], Rule::query($query, $rules));
    }

    #[TestWith(["a\0b"])]
    #[TestWith(["A\xffB"])]
    #[TestWith(["caf\xc3"])]
    public function testAStringIsUtf8WithNoNulCharacter(string $name): void
    {
        self::assertSame(
            ['name' => ['The name field must be a string.']],
            ValidationErrors::of(new Validator(UnreadTables::get()), ['name' => $name], ['name' => 'string']),
        );
    }

    public function testAStringOfUtf8IsAccepted(): void
    {
        self::assertSame(
            [],
            ValidationErrors::of(new Validator(UnreadTables::get()), ['name' => 'café'], ['name' => 'string']),
        );
    }

    public function testUniqueSeesAnotherRowBesideTheOneBeingUpdated(): void
    {
        $file = new TableFile([['email' => 'ada@orbelhq.com'], ['email' => 'ada@orbelhq.com']]);
        $validator = new Validator($file->tables());

        try {
            $errors = ValidationErrors::of($validator, ['email' => 'ada@orbelhq.com'], ['email' => 'unique:users'], 1);
        } finally {
            $file->remove();
        }

        self::assertSame(['email' => ['The email field is already taken.']], $errors);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, list<string>>
     */
    private function errors(array $input, string $rules): array
    {
        try {
            new Validator(UnreadTables::get())->validate($input, [(string) array_key_first($input) => $rules]);

            return [];
        } catch (ValidationException $error) {
            return $error->errors;
        }
    }

    private static function file(int $bytes): UploadedFile
    {
        return new UploadedFile(Stream::create(str_repeat('a', $bytes)), $bytes, UPLOAD_ERR_OK);
    }
}
