<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * A resource that reads its text as a level: no sample text is one, so its schema is unknown.
 *
 * @extends Resource<Memo>
 */
final class LevelResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['level' => Level::from($this->model->text ?? 'none')->value];
    }
}
