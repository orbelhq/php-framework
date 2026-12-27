<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class MakeApiCommandTest extends ProjectTestCase
{
    public function testEachPathThatCreatesIsADomain(): void
    {
        $this->document([
            '/v1/lamps' => self::post(['id' => ['type' => 'integer'], 'is_new' => ['type' => 'boolean']], ['is_new']),
            '/v3/product-lines' => self::post(['name' => ['type' => 'string']]),
            '/v1/lamps/{id}' => ['get' => []],
            '/health' => self::post(['name' => ['type' => 'string']]),
        ]);
        $printed = CommandRun::passed(new MakeApiCommand($this->project), []);

        self::assertStringContainsString("Written: src/Lamps/Lamp.php\n", $printed);
        self::assertStringContainsString("Written: src/ProductLines/ProductLine.php\n", $printed);
        self::assertStringEndsWith("Create the tables with orbel migrate, then run orbel check.\n", $printed);
        self::assertStringContainsString(
            '->versions(3)',
            $this->contents('bootstrap/app.php'),
        );
        self::assertStringContainsString(
            "final class ProductLineV3Routes\n",
            $this->contents('src/ProductLines/ProductLineV3Routes.php'),
        );
    }

    public function testAVersionThatCannotBeOpenedWritesNothing(): void
    {
        $this->write('bootstrap/app.php', '<?php return static function ($app): void {};');
        $this->document(['/v3/lamps' => self::post(['name' => ['type' => 'string']])]);

        try {
            CommandRun::of(new MakeApiCommand($this->project), []);
            self::fail('The command wrote a domain that no version serves.');
        } catch (RuntimeException) {
            self::assertDirectoryDoesNotExist($this->project . '/src/Lamps');
        }
    }

    public function testAListThatMayBeNullKeepsItsRules(): void
    {
        $words = ['type' => ['array', 'null'], 'items' => ['type' => 'string'], 'minItems' => 2];
        $this->document(['/v1/lamps' => self::post(['words' => $words])]);
        CommandRun::passed(new MakeApiCommand($this->project), []);

        self::assertStringContainsString(
            "    #[ListOf('string'), Min(2)]\n    public ?array \$words = null;\n",
            $this->contents('src/Lamps/CreateLampParams.php'),
        );
        self::assertStringContainsString("'words' => ['a', 'a'],", $this->contents('tests/Feature/LampsTest.php'));
        self::assertStringContainsString(
            "    /** @var list<string>|null */\n    #[Column]\n    public private(set) ?array \$words;\n",
            $this->contents('src/Lamps/Lamp.php'),
        );
    }

    public function testADomainThatIsThereIsLeftAsItIs(): void
    {
        $this->write('src/Lamps/Lamp.php', 'mine');
        $this->document(['/v1/lamps' => self::post(['name' => ['type' => 'string']])]);

        self::assertSame(
            "Already there: src/Lamps\n",
            CommandRun::passed(new MakeApiCommand($this->project), ['openapi.json']),
        );
    }

    public function testADocumentWithoutACreationSaysSo(): void
    {
        $this->document(['/v1/lamps' => ['get' => []]]);

        self::assertSame(
            "No POST /v1/products in the document.\n",
            CommandRun::passed(new MakeApiCommand($this->project), [$this->project . '/openapi.json']),
        );
    }

    /**
     * @param array<string, mixed> $field
     */
    #[TestWith([['type' => 'object'], 'type "object" is not supported'])]
    #[TestWith([['type' => 'string', 'pattern' => '^a'], 'pattern "^a" is not supported'])]
    #[TestWith([['type' => 'string', 'format' => 'ipv4'], 'format "ipv4" is not supported'])]
    #[TestWith([['type' => 'string', 'enum' => [1.5]], 'enum [1.5] is not supported'])]
    #[TestWith([['type' => 'string', 'minLength' => 'a'], 'minLength "a" is not supported'])]
    #[TestWith([['type' => 'string', 'minLength' => 90], 'no short example fits its rules'])]
    #[TestWith([['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 9], 'no short example fits its'])]
    #[TestWith([['type' => 'array', 'items' => ['type' => 'array']], 'items {"type":"array"} is not supported'])]
    #[TestWith([['type' => 'integer', 'minimum' => 3, 'maximum' => 2], 'no example fits its rules'])]
    #[TestWith([['type' => 'integer', 'minimum' => 1e30], 'no example fits its rules'])]
    #[TestWith([['$ref' => '#/components/none'], 'leads nowhere'])]
    public function testAFieldThatTheCodeCannotFollowRefusesItsResource(array $field, string $reason): void
    {
        $this->document(['/v1/lamps' => self::post(['size' => $field])]);
        [$exitCode, $printed] = CommandRun::of(new MakeApiCommand($this->project), []);

        self::assertSame(1, $exitCode);
        self::assertStringStartsWith('Not written: /v1/lamps: "size": ', $printed);
        self::assertStringContainsString($reason, $printed);
        self::assertDirectoryDoesNotExist($this->project . '/src/Lamps');
    }

    public function testAPathThatIsNoPluralOrHasNoBodyIsRefused(): void
    {
        $this->document(['/v1/lamp' => self::post([]), '/v1/lamps' => ['post' => []]]);
        [, $printed] = CommandRun::of(new MakeApiCommand($this->project), []);

        self::assertStringContainsString(
            'Not written: /v1/lamp: The name "lamp" is not the plural of a model, such as product-lines',
            $printed,
        );
        self::assertStringContainsString('Not written: /v1/lamps: its POST has no JSON body', $printed);
    }

    #[TestWith([null, 'There is no OpenAPI document at "'])]
    #[TestWith(['{', '" is not an OpenAPI document in JSON: '])]
    #[TestWith(['{"openapi": "3.1.0"}', '" is not an OpenAPI document: it has no paths.'])]
    public function testAnotherFileIsRefused(?string $contents, string $message): void
    {
        if ($contents !== null) {
            $this->write('openapi.json', $contents);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        CommandRun::of(new MakeApiCommand($this->project), []);
    }

    /**
     * @param array<string, mixed> $paths
     */
    private function document(array $paths): void
    {
        $this->write('openapi.json', json_encode(['openapi' => '3.1.0', 'paths' => $paths], JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $required
     *
     * @return array<string, mixed>
     */
    private static function post(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties, 'required' => $required];

        return ['post' => ['requestBody' => ['content' => ['application/json' => ['schema' => $schema]]]]];
    }
}
