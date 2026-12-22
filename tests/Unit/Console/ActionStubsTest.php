<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ActionStubs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActionStubsTest extends TestCase
{
    private const array VALUES = [
        '{{name}}' => 'Book',
        '{{one}}' => 'a book',
        '{{many}}' => 'books',
        '{{index}}' => '[]',
        '{{store}}' => '[]',
        '{{update}}' => '[]',
    ];

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function domains(): iterable
    {
        $others = ['index', 'show', 'update', 'destroy'];

        foreach (range(0, 15) as $mask) {
            $isChosen = static fn(int $bit): bool => ($mask >> $bit & 1) === 1;
            $chosen = array_values(array_filter($others, $isChosen, ARRAY_FILTER_USE_KEY));

            yield implode(',', ['store', ...$chosen]) => [['store', ...$chosen]];
        }
    }

    /**
     * @param list<string> $actions
     */
    #[DataProvider('domains')]
    public function testTheControllerAndTheServiceImportWhatTheyName(array $actions): void
    {
        $values = ActionStubs::values($actions, self::VALUES);

        self::assertSame(self::named($values['{{methods}}']), self::imported($values['{{controllerUses}}']));
        self::assertSame(self::named($values['{{useCases}}']), self::imported($values['{{serviceUses}}']));
    }

    public function testTheServiceFindsAModelForTheFacade(): void
    {
        self::assertStringContainsString(
            'public function find(int $id): Book',
            ActionStubs::values(['store'], self::VALUES)['{{useCases}}'],
        );
    }

    public function testTheActionsKeepTheOrderOfADomain(): void
    {
        $routes = ActionStubs::values(['destroy', 'store', 'index'], self::VALUES)['{{routes}}'];

        self::assertMatchesRegularExpression("/'index'.*'store'.*'destroy'/s", $routes);
    }

    /**
     * @return list<string>
     */
    private static function named(string $code): array
    {
        preg_match_all('/\b(Input|Page|Paginated)\b/', $code, $matches);
        $classes = array_values(array_unique($matches[1]));
        sort($classes);

        return $classes;
    }

    /**
     * @return list<string>
     */
    private static function imported(string $uses): array
    {
        preg_match_all('/^use Orbel\\\\(?:Domain|Http)\\\\(\w+);$/m', $uses, $matches);
        sort($matches[1]);

        return $matches[1];
    }
}
