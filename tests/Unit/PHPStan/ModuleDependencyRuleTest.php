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

    private const string STRAY_LAYER = 'Shop\Stray\Interface\StrayResource is in a layer of the module Shop\Stray: '
        . 'go through the façade at its root.';

    /** @var array<string, list<string>> */
    private array $modules = self::MODULES;

    public function testAModuleUsesOnlyTheModulesItMayUse(): void
    {
        $this->analyse([self::fixture()], [
            ['The module Shop\Orders may not use Shop\Billing: go through a module it depends on.', 17],
            ['The module Shop\Orders may not use Shop\Shipping: go through a module it depends on.', 17],
            [self::STRAY_LAYER, 21],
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

        $this->analyse([self::fixture()], [[self::STRAY_LAYER, 21]]);
    }

    public function testAnotherModuleIsReachedThroughItsRootNeverItsLayers(): void
    {
        $layer = '%s is in a layer of the module Shop\Catalog: go through the façade at its root.';

        $this->analyse([dirname(self::fixture()) . '/Layers.phps'], [
            [sprintf($layer, 'Shop\Catalog\Application\ProductRepository'), 22],
            [sprintf($layer, 'Shop\Catalog\Infrastructure\ProductTable'), 22],
            [sprintf($layer, 'Shop\Catalog\Interface\ProductResource'), 22],
        ]);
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
