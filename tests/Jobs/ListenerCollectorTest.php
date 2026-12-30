<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use PHPUnit\Framework\TestCase;

final class ListenerCollectorTest extends TestCase
{
    public function testReadsTheListenersOfAFileInTheirOrder(): void
    {
        $listeners = Declared::by(static function (): void {
            Listen::to('BreadBaked', WrapBread::class);
            Listen::to('BreadBaked', WeighBread::class);
        });

        self::assertSame(['WrapBread', 'WeighBread'], array_column($listeners, 'name'));
    }

    public function testRefusesAFileWithoutAnyListener(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ShippingListeners.php declares no listener.');

        Declared::by(static function (): void {});
    }

    public function testRefusesAListenerOutsideOfItsFile(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('a listener is declared in src/<Domain>/EntryPoints/<Name>Listeners.php');

        Listen::to('BreadBaked', WrapBread::class);
    }
}
