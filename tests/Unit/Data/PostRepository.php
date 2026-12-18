<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Repository;

/**
 * @extends Repository<Post>
 */
final class PostRepository extends Repository
{
    protected string $model = Post::class;
}
