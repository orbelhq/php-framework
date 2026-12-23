<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\ModuleDependencyRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ModuleDependencyRule>
 */
final class ModuleDependencyRuleTest extends RuleTestCase
{
    private const array MODULES = [
        'Shop\Order' => [],
        'Shop\Orders' => ['Shop\Catalog'],
        'Shop\Catalog' => [],
        'Shop\Billing' => [],
        'Shop\Shipping' => ['Shop\Catalog'],
    ];

    /** @var array<string, list<string>> */
    private array $modules = self::MODULES;

    public function testAModuleUsesOnlyTheModulesItMayUse(): void
    {
        $this->analyse([self::fixture()], [
            ['The module Shop\Orders may not use Shop\Billing: go through a module it depends on.', 17],
            ['The module Shop\Orders may not use Shop\Shipping: go through a module it depends on.', 17],
        ]);
    }

    public function testAnotherModuleIsUsedWhereverItsNameIsWritten(): void
    {
        $message = 'The module Shop\Orders may not use Shop\Billing: go through a module it depends on.';

        $this->analyse([dirname(self::fixture()) . '/Uses.phps'], [[$message, 13], [$message, 14], [$message, 15]]);
    }

    public function testAModuleMayUseEachModuleItLists(): void
    {
        $this->modules['Shop\Orders'] = ['Shop\Catalog', 'Shop\Billing', 'Shop\Shipping'];

        $this->analyse([self::fixture()], []);
    }

    public function testANamespaceThatTheMapDoesNotListIsAModuleThatUsesNoOther(): void
    {
        $join = 'list Shop\Stray in parameters.orbel.modules with the modules it uses.';

        $this->analyse([dirname(self::fixture()) . '/Stray.phps'], [
            ['The module Shop\Stray may not use Shop\Catalog: ' . $join, 13],
            ['The module Shop\Stray may not use Shop\Lost: ' . $join, 13],
        ]);
    }

    public function testCodeRightUnderTheRootNamespaceIsInNoModule(): void
    {
        $this->analyse([dirname(self::fixture()) . '/Root.phps'], [
            ['The code of Shop is in no module: move it into one, such as Shop\Orders.', 11],
        ]);
    }

    public function testAnEmptyMapLeavesAnotherRootAlone(): void
    {
        $this->modules = [];
        $files = array_map(static fn(string $file): string => dirname(self::fixture()) . '/' . $file, [
            'global.phps',
            'Root.phps',
            'Stray.phps',
        ]);

        $this->analyse($files, []);
    }

    public function testCodeOutsideTheRootNamespaceMayUseAnyModule(): void
    {
        $this->analyse([dirname(self::fixture()) . '/Outside.phps', dirname(self::fixture()) . '/global.phps'], []);
    }

    public function testAnEmptyMapStillKeepsTheModulesOfAppApart(): void
    {
        $this->modules = [];
        $join = 'list App\Orders in parameters.orbel.modules with the modules it uses.';

        $this->analyse([dirname(self::fixture()) . '/Project.phps'], [
            ['The module App\Orders may not use App\Users: ' . $join, 13],
        ]);
    }

    public function testAModuleOfTheMapMayBeDeeperThanTheRoot(): void
    {
        $this->modules = ['Shop\Orders\Sales' => ['Shop\Catalog'], 'Shop\Catalog' => [], 'Shop\Billing' => []];

        $this->analyse([dirname(self::fixture()) . '/Sale.phps'], [
            ['The module Shop\Orders\Sales may not use Shop\Billing: go through a module it depends on.', 12],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new ModuleDependencyRule($this->modules);
    }

    private static function fixture(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Modules/Orders.phps';
    }
}
