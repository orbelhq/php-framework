<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use LogicException;
use Orbel\Http\Resource;

/**
 * @extends Resource<Memo>
 */
final class MemoResource extends Resource
{
    public function toArray(): array
    {
        return ['text' => $this->model->text ?? throw new LogicException('A memo has a text.')];
    }
}
