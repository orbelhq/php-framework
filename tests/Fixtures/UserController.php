<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use Psr\Http\Message\ResponseInterface;

final readonly class UserController
{
    public function __construct(private UserRepository $users) {}

    /**
     * @return Paginated<UserResource>
     */
    public function index(Page $page): Paginated
    {
        return UserResource::collection($this->users->paginate($page));
    }

    public function show(int $id): UserResource
    {
        $user = $this->users->find($id);

        if ($user === null) {
            throw new HttpException(404, sprintf('User %d does not exist.', $id));
        }

        return UserResource::make($user);
    }

    public function store(Input $input): ResponseInterface
    {
        return Json::created(UserResource::make(new User(3, $input->string('name'))));
    }

    public function destroy(int $id): null
    {
        if ($this->users->find($id) === null) {
            throw new HttpException(404, sprintf('User %d does not exist.', $id));
        }

        return null;
    }
}
