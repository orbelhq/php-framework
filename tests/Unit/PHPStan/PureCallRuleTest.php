<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\PureCallRule;
use Orbel\Tests\Fixtures\RuleClasses;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<PureCallRule>
 */
final class PureCallRuleTest extends RuleTestCase
{
    private const string FILE = '/Fixtures/PHPStan/Roles/src/Sales/Domain/Receipt.phps';

    private const string PURE = '() is not for App\Sales\Domain, which is pure: it computes, and a port reaches the '
        . 'rest.';

    /** @var list<string> */
    private array $pure = ['App\Sales\Domain'];

    public function testAPureDomainComputesAndReachesNothing(): void
    {
        $this->analyse([dirname(__DIR__, 2) . self::FILE], [
            ['file_get_contents' . self::PURE, 24],
            ['getenv' . self::PURE, 24],
            ['fopen' . self::PURE, 29],
            ['posix_getpid' . self::PURE, 30],
            ['DeepCopy\deep_copy' . self::PURE, 31],
        ]);
    }

    public function testALayerDomainIsPureWithoutAList(): void
    {
        $this->pure = ['App\Sales\Dom'];

        $this->testAPureDomainComputesAndReachesNothing();
    }

    public function testAnotherNamespaceIsLeftAlone(): void
    {
        $file = dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles/src/Sales/Application/ExportSales.phps';

        $this->analyse([$file], []);
    }

    public function testAListedNamespaceIsPure(): void
    {
        $this->pure = ['App\Sales\Application'];
        $refusal = '() is not for App\Sales\Application, which is pure: it computes, and a port reaches the rest.';

        $this->analyse([dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles/src/Sales/Application/ExportSales.phps'], [
            ['getenv' . $refusal, 11],
            ['curl_init' . $refusal, 12],
            ['file_get_contents' . $refusal, 14],
        ]);
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        RuleClasses::load();
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new PureCallRule($this->pure, self::createReflectionProvider());
    }
}
