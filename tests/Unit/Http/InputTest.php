<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Http;

use Orbel\Http\Input;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    public function testTypedReadersReturnTheValueOnlyWhenItHasTheirType(): void
    {
        $input = new Input(['age' => 36, 'admin' => true, 'name' => 'Ada']);

        self::assertSame(36, $input->int('age'));
        self::assertSame(0, $input->int('name'));
        self::assertSame(18, $input->int('missing', 18));
        self::assertTrue($input->bool('admin'));
        self::assertFalse($input->bool('age'));
        self::assertTrue($input->bool('missing', true));
    }
}
