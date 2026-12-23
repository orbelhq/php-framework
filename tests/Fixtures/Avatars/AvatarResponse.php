<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Avatars;

use Orbel\Http\Response;

/**
 * @extends Response<object>
 */
final class AvatarResponse extends Response
{
    public string $path;

    public string $title;

    public int $rank;
}
