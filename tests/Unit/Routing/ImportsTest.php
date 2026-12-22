<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Filesystem\Folders;
use Orbel\Routing\Imports;
use Orbel\Tests\Fixtures\Imports\Imported;
use Orbel\Tests\Fixtures\WrittenClass;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

final class ImportsTest extends TestCase
{
    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-imports-' . bin2hex(random_bytes(4));
        Folders::create($this->folder, 0o700);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    #[TestWith(['Note', 'Orbel\Tests\Fixtures\Note'])]
    #[TestWith(['Author', 'Orbel\Tests\Fixtures\User'])]
    #[TestWith(['Input', 'Orbel\Http\Input'])]
    #[TestWith(['Base', 'Orbel\Http\Resource'])]
    #[TestWith(['Closure', 'Closure'])]
    #[TestWith(['Shared\Model', 'Orbel\Tests\Fixtures\Model'])]
    #[TestWith(['note', 'Orbel\Tests\Fixtures\Note'])]
    public function testAnImportedNameIsItsClass(string $name, string $class): void
    {
        self::assertSame($class, self::imports()->resolve($name));
    }

    #[TestWith(['Ghost'])]
    #[TestWith(['Stamped'])]
    #[TestWith(['Prefix'])]
    public function testANameThatNoImportGivesIsInTheNamespace(string $name): void
    {
        self::assertSame('Orbel\Tests\Fixtures\Imports\\' . $name, self::imports()->resolve($name));
    }

    public function testAFullyQualifiedNameIsTheNameAsWritten(): void
    {
        self::assertSame('Note', self::imports()->resolve('\Note'));
        self::assertSame('Orbel\Domain\Page', self::imports()->resolve('\Orbel\Domain\Page'));
    }

    public function testAnImportIsReadAsPhpReadsItWhateverItsCaseAndItsComments(): void
    {
        $imports = $this->written(
            "namespace Orbel\\Tests\\Written;\nUSE \\Orbel\\Domain\\Page AS Sheet;\n"
            . "use /* the group */ Orbel\\Data \\ { Model , Plural as Words };\n",
        );

        self::assertSame('Orbel\Domain\Page', $imports->resolve('Sheet'));
        self::assertSame('Orbel\Data\Model', $imports->resolve('Model'));
        self::assertSame('Orbel\Data\Plural', $imports->resolve('Words'));
    }

    public function testAFunctionAConstantAListAStringAndATrailingCommaAreRead(): void
    {
        $imports = $this->written(
            "namespace Orbel\\Tests\\Written;\nUSE FUNCTION Orbel\\Http\\json;\nuse const Orbel\\Http\\LIMIT;\n"
            . "use Orbel\\Domain\\Page, Orbel\\Http\\Input as Fields;\nuse Orbel\\Data\\{Model, Plural,};\n"
            . "#[Described('please use this; ok')]\n",
        );

        self::assertSame('Orbel\Tests\Written\json', $imports->resolve('json'));
        self::assertSame('Orbel\Tests\Written\LIMIT', $imports->resolve('LIMIT'));
        self::assertSame('Orbel\Domain\Page', $imports->resolve('Page'));
        self::assertSame('Orbel\Http\Input', $imports->resolve('Fields'));
        self::assertSame('Orbel\Data\Plural', $imports->resolve('Plural'));
        self::assertSame('Orbel\Tests\Written\Data\Model', $imports->resolve('Data\Model'));
        self::assertSame('Orbel\Tests\Written\this', $imports->resolve('this'));
    }

    public function testAFileWithoutNamespaceReadsItsFirstImport(): void
    {
        $imports = $this->written("use Orbel\\Domain\\Page;\n");

        self::assertSame('Orbel\Domain\Page', $imports->resolve('Page'));
        self::assertSame('Note', $imports->resolve('Note'));
    }

    public function testAClassWithoutAFileHasNoImport(): void
    {
        self::assertSame('User', Imports::of(new ReflectionClass(stdClass::class))->resolve('User'));
    }

    private function written(string $header): Imports
    {
        return Imports::of(new ReflectionClass(WrittenClass::load($this->folder, $header)));
    }

    private static function imports(): Imports
    {
        return Imports::of(new ReflectionClass(Imported::class));
    }
}
