<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<Gadget>
 */
final class GadgetResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return [
            'price' => $this->model->price,
            'available' => $this->model->available,
            'tags' => $this->model->tags,
            'released_at' => $this->model->releasedAt->format(DATE_ATOM),
            'status' => $this->model->status->value,
            'note' => $this->model->note,
            'label' => $this->model->note ?? 'No note',
        ];
    }
}
