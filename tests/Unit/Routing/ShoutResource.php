<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;
use TypeError;

/**
 * A resource that needs the text of its memo, as a string function would: the text stays a string in its schema.
 *
 * @extends Resource<Memo>
 */
final class ShoutResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        $text = $this->model->text ?? throw new TypeError('strtoupper(): Argument #1 must be of type string');

        return ['text' => strtoupper($text)];
    }
}
