<?php

declare(strict_types=1);

namespace Shop\Users\Application;

use RuntimeException;
use Shop\Users\Interface\UserResource;

final class Uses
{
    /**
     * Reads the layer over it in every way.
     */
    public function names(object $user): bool
    {
        try {
            new UserResource();
            UserResource::of($user);
            UserResource::$last = $user;
            $user->show(UserResource::of(...));
        } catch (RuntimeException | UserResource) {
        }

        return false;
    }
}
