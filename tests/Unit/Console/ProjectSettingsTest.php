<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ModuleMap;
use Orbel\Console\ProjectCode;
use Orbel\Console\ProjectSettings;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\CannedRunner;
use Override;
use PHPUnit\Framework\TestCase;

final class ProjectSettingsTest extends TestCase
{
    private const string CYCLE = 'PHPStan settings: orbel.modules has a cycle among %s: remove one of these uses or '
        . 'merge modules';

    private const string UNLISTED = 'PHPStan settings: orbel.modules does not list %s: name each module with the '
        . 'modules it may use';

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-settings-' . bin2hex(random_bytes(4));
        Folders::create($this->project, Folders::PRIVATE_FOLDER);
        Files::write($this->project . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": ["src/", "lib"]}}}');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAMapWhoseUsesAllLeadSomewhereElseIsRight(): void
    {
        $modules = ['App\Billing' => ['App\Users'], 'App\Orders' => ['App\Billing', 'App\Users'], 'App\Users' => []];

        self::assertSame([], $this->bypasses($modules));
    }

    public function testAMapOfModulesWithACycleIsRefused(): void
    {
        $modules = [
            'App\Billing' => ['App\Orders'],
            'App\Orders' => ['App\Users', 'App\Billing'],
            'App\Reports' => ['App\Orders'],
            'App\Users' => [],
        ];

        self::assertSame([sprintf(self::CYCLE, 'App\Billing, App\Orders')], $this->bypasses($modules));
    }

    public function testAModuleThatUsesItselfIsACycle(): void
    {
        self::assertSame(
            [sprintf(self::CYCLE, 'App\Users')],
            $this->bypasses(['App\Users' => ['App\Users'], 'App\Orders' => ['App\Users']]),
        );
    }

    public function testEachFolderOfTheCodeIsAModuleOfTheMap(): void
    {
        foreach (['src/Billing', 'src/Users', 'lib/Reports', 'vendor/Shop'] as $folder) {
            Folders::create($this->project . '/' . $folder, Folders::PRIVATE_FOLDER);
        }

        Files::write($this->project . '/src/Kernel.php', "<?php\n");

        self::assertSame(
            [sprintf(self::UNLISTED, 'App\Billing'), sprintf(self::UNLISTED, 'App\Reports')],
            $this->bypasses(['App\Users' => []]),
        );
    }

    public function testTheCodeOfTheTestsUnderThePrefixOfTheCodeHasItsModules(): void
    {
        $dev = '"autoload-dev": {"psr-4": {"App\\\\": "fakes/", "App\\\\Tests\\\\Unit\\\\": "tests/", '
            . '"Tests\\\\": "t/"}}';
        Files::write($this->project . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": "src/"}}, ' . $dev . '}');
        Folders::create($this->project . '/src/Users', Folders::PRIVATE_FOLDER);
        Folders::create($this->project . '/fakes/Payments', Folders::PRIVATE_FOLDER);
        Folders::create($this->project . '/fakes/Users', Folders::PRIVATE_FOLDER);

        self::assertSame(
            array_map(static fn(string $module): string => sprintf(self::UNLISTED, $module), [
                'App\Users',
                'App\Payments',
                'App\Tests',
            ]),
            $this->bypasses([]),
        );
    }

    public function testTheEmptyPrefixHoldsNoModule(): void
    {
        Files::write($this->project . '/composer.json', '{"autoload": {"psr-4": {"": "src/"}}, '
            . '"autoload-dev": {"psr-4": {"Tests\\\\": "tests/"}}}');
        Folders::create($this->project . '/src/Users', Folders::PRIVATE_FOLDER);

        self::assertSame(
            ['composer.json: autoload loads "", which takes over the classes of every package: give it a namespace of '
                . 'its own'],
            $this->bypasses([]),
        );
    }

    public function testAModuleOfTheMapIsANamespaceRightUnderThePrefixOfTheCode(): void
    {
        $line = 'PHPStan settings: orbel.modules names %s, which is not a namespace right under the prefix of the code';

        self::assertSame(
            [sprintf($line, 'Decoy\X'), sprintf($line, 'App\Users\Domain'), sprintf($line, 'App')],
            $this->bypasses(['Decoy\X' => [], 'App\Users' => [], 'App\Users\Domain' => [], 'App' => []]),
        );
    }

    public function testAFolderOfTheCodeOutsideTheProjectIsNotListed(): void
    {
        Files::write($this->project . '/composer.json', '{"autoload": {"psr-4": {"App\\\\": "vendor/acme/"}}}');
        Folders::create($this->project . '/vendor/acme/Shop', Folders::PRIVATE_FOLDER);

        self::assertSame(
            ['composer.json: autoload loads App\ from vendor/acme/, outside the code of the project'],
            $this->bypasses([]),
        );
    }

    public function testAMapThatCannotBeReadIsRefused(): void
    {
        $map = new ModuleMap(new CannedRunner('Could not open input file'));
        $settings = new ProjectSettings(new ProjectCode($this->project), $map);

        self::assertSame(
            ['PHPStan settings: orbel.modules cannot be read. Could not open input file'],
            $settings->bypasses(),
        );
    }

    /**
     * @param array<string, list<string>> $modules
     *
     * @return list<string>
     */
    private function bypasses(array $modules): array
    {
        $map = new ModuleMap(CannedRunner::phpstan(['orbel' => ['modules' => $modules]]));

        return new ProjectSettings(new ProjectCode($this->project), $map)->bypasses();
    }
}
