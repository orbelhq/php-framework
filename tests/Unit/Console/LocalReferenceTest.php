<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\LocalReference;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LocalReferenceTest extends TestCase
{
    private const array DOCUMENT = ['components' => ['schemas' => [
        'Book' => ['type' => 'object'],
        'Novel' => ['$ref' => '#/components/schemas/Book'],
        'a/b c~' => ['type' => 'string'],
        'x~1y' => ['type' => 'boolean'],
        'Loop' => ['$ref' => '#/components/schemas/Loop'],
    ]]];

    public function testAReferenceGivesItsTarget(): void
    {
        self::assertSame(['type' => 'object'], self::resolved('#/components/schemas/Book'));
    }

    public function testAReferenceToAReferenceGivesTheLastTarget(): void
    {
        self::assertSame(['type' => 'object'], self::resolved('#/components/schemas/Novel'));
    }

    public function testATokenIsDecodedAsAJsonPointerInAFragment(): void
    {
        self::assertSame(['type' => 'string'], self::resolved('#/components/schemas/a~1b%20c~0'));
    }

    public function testATildeIsDecodedAfterTheSlash(): void
    {
        self::assertSame(['type' => 'boolean'], self::resolved('#/components/schemas/x~01y'));
    }

    public function testAnEncodedSlashSeparatesTwoTokensAsTheFragmentIsDecodedFirst(): void
    {
        self::assertSame(['type' => 'object'], self::resolved('#/components%2Fschemas/Book'));
    }

    public function testTheErrorEscapesTheControlCharactersOfTheReference(): void
    {
        $this->expectExceptionMessage('make:api cannot follow the reference "#/x\\u007f\\u009b":');

        self::resolved("#/x\x7f\u{9b}");
    }

    public function testANodeWithoutReferenceIsKept(): void
    {
        $reference = new LocalReference(self::DOCUMENT);

        self::assertSame([['type' => 'string'], 'text', null], [
            $reference->resolved(['type' => 'string']),
            $reference->resolved('text'),
            $reference->resolved(null),
        ]);
    }

    #[TestWith(['other.json#/components/schemas/Book'])]
    #[TestWith(['#/components/schemas/Missing'])]
    #[TestWith(['#/components/schemas/Loop'])]
    public function testAReferenceThatLeadsNowhereStopsTheCommand(string $reference): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(sprintf(
            'make:api cannot follow the reference %s: it reads the references inside the document, such as '
                . '"#/components/schemas/Book", at most 8 deep. Nothing was written.',
            json_encode($reference, JSON_UNESCAPED_SLASHES),
        )));

        self::resolved($reference);
    }

    public function testTheEighthReferenceIsStillFollowed(): void
    {
        self::assertSame(['type' => 'integer'], new LocalReference(self::chain())->resolved(['$ref' => '#/n1']));
    }

    public function testTheNinthReferenceStopsTheCommand(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('make:api cannot follow the reference "#/n8"');

        new LocalReference(self::chain())->resolved(['$ref' => '#/n0']);
    }

    /**
     * `n0` to `n7` each refer to the next one, `n8` is a schema.
     *
     * @return array<string, array<string, string>>
     */
    private static function chain(): array
    {
        $steps = range(0, 7);
        $names = array_map(static fn(int $step): string => 'n' . $step, $steps);
        $refer = static fn(int $step): array => ['$ref' => '#/n' . ($step + 1)];
        $chain = array_combine($names, array_map($refer, $steps));

        return [...$chain, 'n8' => ['type' => 'integer']];
    }

    private static function resolved(string $reference): mixed
    {
        return new LocalReference(self::DOCUMENT)->resolved(['$ref' => $reference]);
    }
}
