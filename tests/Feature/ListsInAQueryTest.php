<?php

declare(strict_types=1);

namespace Orbel\Tests\Feature;

use Orbel\Routing\Route;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\Api;
use Orbel\Tests\Fixtures\ListsParams;
use Orbel\Tests\Fixtures\ToolClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A list in a query string: its name is repeated, `?ids=1&ids=2`, as in the other languages of Orbel.
 */
final class ListsInAQueryTest extends TestCase
{
    #[TestWith(['ids=1&ids=2', [1, 2]])]
    #[TestWith(['ids=1', [1]])]
    #[TestWith(['ids=1&ids=', [1]])]
    #[TestWith(['ids=', null])]
    #[TestWith(['ids[]=1', null])]
    public function testEachValueIsAnElement(string $query, mixed $ids): void
    {
        new TestClient(Api::of([self::route()]))->get('/lists?' . $query)->assertJson(['data' => ['ids' => $ids]]);
    }

    public function testAnElementIsRefusedAtItsPlace(): void
    {
        $client = new TestClient(Api::of([self::route()]));

        $client->get('/lists?ids=1&ids=x')->assertInvalid('ids.1');
        $client->get('/lists?ids=1&ids=2&ids=3')->assertInvalid('ids');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[TestWith([['ids' => [1, null, 2], 'count' => null], [1, 2]])]
    #[TestWith([['count' => 3], null])]
    public function testAToolGivesTheElementsOfAList(array $arguments, mixed $ids): void
    {
        $result = new ToolClient(Api::of([self::route()]))->call('get_lists', $arguments);

        self::assertSame(['data' => ['ids' => $ids]], $result['structuredContent'] ?? null);
    }

    public function testAToolGivesOneValueToAnotherField(): void
    {
        $result = new ToolClient(Api::of([self::route()]))->call('get_lists', ['count' => [1, 2]]);

        self::assertTrue($result['isError']);
    }

    private static function route(): Route
    {
        return Route::get('/lists', static fn(ListsParams $params): array => ['ids' => $params->ids])->mcp();
    }
}
