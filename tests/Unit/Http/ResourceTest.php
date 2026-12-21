<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use LogicException;
use Orbel\Data\Model;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
use PHPUnit\Framework\TestCase;

final class ResourceTest extends TestCase
{
    public function testAResourceReadsTheFieldsOfItsModel(): void
    {
        self::assertSame(
            ['id' => 1, 'name' => 'ARC', 'same' => true],
            LampResource::make(self::lamp(1, 'Arc'))->toArray(),
        );
    }

    public function testAMissingPropertyIsAnErrorAtRuntimeAsForPhpStan(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no public property $color');

        LampResource::make(self::lamp(1, 'Arc'))->__get('color');
    }

    public function testACollectionWrapsAListOrAPage(): void
    {
        $lamps = [self::lamp(1, 'Arc'), self::lamp(2, 'Desk')];
        $list = LampResource::collection($lamps);
        $page = LampResource::collection(new Paginated($lamps, new Pages(new Page(1, 2), 42)));

        self::assertEquals(LampResource::make($lamps[1]), $list[1]);
        self::assertSame(
            [
                'data' => [['id' => 1, 'name' => 'ARC', 'same' => true], ['id' => 2, 'name' => 'DESK', 'same' => true]],
                'meta' => ['page' => 1, 'per_page' => 2, 'total' => 42, 'last_page' => 21],
            ],
            Json::decode((string) Json::ok($page)->getBody()),
        );
    }

    private static function lamp(int $id, string $name): Lamp
    {
        return Model::make(Lamp::class, ['id' => $id, 'name' => $name, 'secret' => 'hidden']);
    }
}
