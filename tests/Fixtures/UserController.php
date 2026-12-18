<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Psr\Http\Message\ResponseInterface;

final readonly class UserController
{
    public function __construct(private UserRepository $users) {}

    public function show(int $id): UserResource
    {
        $user = $this->users->find($id);
        if ($user === null) {
            throw new HttpException(404, sprintf('User %d does not exist.', $id));
        }

        return new UserResource($id, $user);
    }

    public function store(Input $input): ResponseInterface
    {
        $name = $input->get('name');

        return Json::created(new UserResource(3, is_string($name) ? $name : ''));
    }

    public function destroy(int $id): null
    {
        if ($this->users->find($id) === null) {
            throw new HttpException(404, sprintf('User %d does not exist.', $id));
        }

        return null;
    }
}
