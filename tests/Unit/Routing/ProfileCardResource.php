<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<Profile>
 */
final class ProfileCardResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return [
            'email' => $this->model->email,
            'nickname' => $this->model->nickname,
            'cover_title' => $this->model->cover_title,
        ];
    }
}
