<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Avatars;

use Orbel\Filesystem\Uploads;

final readonly class AvatarController
{
    public function __construct(private Uploads $uploads) {}

    public function create(AvatarParams $params): AvatarResponse
    {
        return AvatarResponse::of((object) [
            'path' => $this->uploads->store($params->photo, 'avatars'),
            'title' => $params->title,
            'rank' => $params->rank,
        ]);
    }
}
