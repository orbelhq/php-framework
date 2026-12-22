<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use LogicException;
use Orbel\Data\Model;
use Orbel\Domain\Page;
use Orbel\Domain\Pages;
use Orbel\Domain\Paginated;
use Orbel\Http\Json;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testAResourceListsTheFieldsOfItsModelInTheirOrder(): void
    {
        $resource = LampFieldsResource::make(self::lamp(1, 'Arc'));

        self::assertSame(['name' => 'Arc', 'id' => 1], $resource->toArray());
        self::assertSame([], $resource->listed([]));
    }

    public function testAListedFieldThatTheModelLacksIsAnError(): void
    {
        $this->expectExceptionObject(new LogicException(sprintf('%s has no public property $color.', Lamp::class)));

        LampFieldsResource::make(self::lamp(1, 'Arc'))->listed(['id', 'color']);
    }

    public function testAMissingPropertyIsAnErrorAtRuntimeAsForPhpStan(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no public property $color');

        LampResource::make(self::lamp(1, 'Arc'))->__get('color');
    }

    public function testAPublicNullPropertyIsNull(): void
    {
        self::assertSame(['color' => null, 'code' => 'S-1'], ShadeResource::make(new Shade())->toArray());
    }

    public function testAResourceReadsTheModelAsItWasWhenMade(): void
    {
        $shade = new Shade();
        $resource = ShadeResource::make($shade);
        $shade->color = 'red';

        self::assertSame(['color' => null, 'code' => 'S-1'], $resource->toArray());
        self::assertSame('red', ShadeResource::make($shade)->color);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableProperties(): array
    {
        return ['private' => ['code'], 'never set' => ['size']];
    }

    #[DataProvider('unreadableProperties')]
    public function testAPrivatePropertyOrOneNeverSetIsAnError(string $name): void
    {
        $this->expectExceptionObject(
            new LogicException(sprintf('%s has no public property $%s.', Shade::class, $name)),
        );

        ShadeResource::make(new Shade())->__get($name);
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

    public function testAResourceRendersInsideAnother(): void
    {
        $lamp = LampFieldsResource::make(self::lamp(1, 'Arc'));
        $lamps = new readonly class ($lamp) {
            public function __construct(public LampFieldsResource $first) {}
        };

        self::assertSame(
            sprintf('{"data":{"main":%1$s,"others":[%1$s],"room":{"first":%1$s}}}', '{"name":"Arc","id":1}'),
            (string) Json::ok(['main' => $lamp, 'others' => [$lamp], 'room' => $lamps])->getBody(),
        );
    }

    private static function lamp(int $id, string $name): Lamp
    {
        return Model::make(Lamp::class, ['id' => $id, 'name' => $name, 'secret' => 'hidden']);
    }
}
