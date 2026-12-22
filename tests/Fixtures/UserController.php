<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Data\Model;
use Orbel\Domain\Page;
use Orbel\Domain\Paginated;
use Orbel\Http\HttpException;
use Orbel\Http\Input;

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

    public function store(Input $input): UserResource
    {
        return UserResource::make(Model::make(User::class, ['id' => 3, 'name' => $input->string('name')]));
    }

    public function destroy(int $id): null
    {
        if ($this->users->find($id) === null) {
            throw new HttpException(404, sprintf('User %d does not exist.', $id));
        }

        return null;
    }
}
