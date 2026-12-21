<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\FunctionMetrics;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;

final class FunctionMetricsTest extends TestCase
{
    private const string EVERY_BRANCH = <<<'PHP'
        <?php
        function sample(array $rows, ?int $limit): int
        {
            $total = 0;
            foreach ($rows as $row) {
                if ($row > 0 && $limit !== null) {
                    $total += $row;
                } elseif ($row < 0 || $row === -1) {
                    $total -= 1;
                } else {
                    $total += 0;
                }
            }
            for ($i = 0; $i < 1; $i++) {}
            while (false) {}
            do {} while (false);
            switch ($limit) {
                case 1:
                    break;
                default:
                    break;
            }
            try {
                $total += $limit ?? 0;
            } catch (\Throwable) {
                $total = 0;
            } finally {
                $limit ??= 1;
            }
            $total += match ($limit) { 1 => 1, 2 => 2, default => 0 };
            $check = static fn(): bool => true and false or true;
            $total += $check() ? 1 : 0;
            $closure = static function (): void {};

            return $total;
        }
        PHP;

    public function testEachPathCountsInTheComplexityAndEachStatementOnce(): void
    {
        self::assertSame(
            ['lines' => 32, 'statements' => 21, 'complexity' => 18, 'nesting' => 2],
            self::measure(self::EVERY_BRANCH),
        );
    }

    public function testAClosureWithABodyOpensABlock(): void
    {
        $code = '<?php function nested(): void { $run = static function (): void { if (true) {} }; }';

        self::assertSame(['lines' => 1, 'statements' => 2, 'complexity' => 2, 'nesting' => 2], self::measure($code));
    }

    public function testAnEmptyFunctionMeasuresNothing(): void
    {
        $code = '<?php function idle(): void {}';

        self::assertSame(['lines' => 0, 'statements' => 0, 'complexity' => 1, 'nesting' => 0], self::measure($code));
    }

    /**
     * @return array{lines: int, statements: int, complexity: int, nesting: int}
     */
    private static function measure(string $code): array
    {
        $nodes = new ParserFactory()->createForNewestSupportedVersion()->parse($code) ?? [];
        $function = new NodeFinder()->findFirstInstanceOf($nodes, Function_::class);
        self::assertInstanceOf(Function_::class, $function);

        return FunctionMetrics::of($function);
    }
}
