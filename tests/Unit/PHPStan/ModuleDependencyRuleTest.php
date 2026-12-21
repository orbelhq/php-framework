<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use LogicException;
use Orbel\PHPStan\ModuleDependencyRule;
use Override;
use PhpParser\Node;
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
    private array $legacy = [];

    public function testAModuleUsesOnlyTheModulesItMayUse(): void
    {
        $this->analyse([self::fixture()], [
            ['The module Shop\Orders may not use Shop\Billing: go through a module it depends on.', 14],
            ['The module Shop\Orders may not use Shop\Shipping: go through a module it depends on.', 14],
        ]);
    }

    public function testAnotherModuleIsReachedThroughItsRootNeverItsLayers(): void
    {
        $layer = '%s is in a layer of the module Shop\Catalog: go through the façade at its root.';

        $this->analyse([dirname(self::fixture()) . '/Layers.php'], [
            [sprintf($layer, 'Shop\Catalog\Application\ProductRepository'), 20],
            [sprintf($layer, 'Shop\Catalog\Interface\ProductResource'), 20],
        ]);
    }

    public function testCodeUnderTheRootNamespaceBelongsToAModule(): void
    {
        $this->analyse([dirname(self::fixture()) . '/Stray.php', dirname(self::fixture()) . '/Root.php'], [
            ['The namespace Shop\Stray is in no module: add its module to parameters.orbel.modules.', 11],
            ['The namespace Shop is in no module: add its module to parameters.orbel.modules.', 11],
        ]);
    }

    public function testCodeOutsideTheRootNamespaceMayUseAnyModule(): void
    {
        $this->analyse([dirname(self::fixture()) . '/Outside.php', dirname(self::fixture()) . '/global.php'], []);
    }

    public function testALegacyDependencyIsAllowedUntilItsRemoval(): void
    {
        $this->legacy = ['Shop\Orders' => ['Shop\Billing', 'Shop\Shipping']];

        $this->analyse([self::fixture()], []);
    }

    public function testTheAllowedDependenciesHaveNoCycle(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The allowed dependencies between modules form a cycle.');

        new ModuleDependencyRule(['Shop\Orders' => ['Shop\Billing'], 'Shop\Billing' => ['Shop\Orders']], []);
    }

    public function testALegacyDependencyMayCloseACycle(): void
    {
        $rule = new ModuleDependencyRule(self::MODULES, ['Shop\Catalog' => ['Shop\Orders']]);

        self::assertSame(Node\Name::class, $rule->getNodeType());
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new ModuleDependencyRule(self::MODULES, $this->legacy);
    }

    private static function fixture(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan/Modules/Orders.php';
    }
}
