<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\UserFilter;
use App\Http\Requests\Api\V1\ReplaceUserRequest;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;

/**
 * @group User management
 *
 * @authenticated
 */
class UserController extends APIController
{
    public function __construct(private UserService $users) {}

    /**
     * List users
     *
     * @queryParam filter[q] string Search name or email. Example: maria
     * @queryParam filter[role] integer Role ID. Example: 5
     * @queryParam sort string id,name,email; prefix - for descending. Example: name
     * @queryParam include string Optional relationship. Example: knowledgeArticles
     */
    public function index(UserFilter $filter)
    {
        $this->authorizeAbility('viewAny', User::class);
        $query = User::filter($filter);
        if ($this->include('knowledgeArticles')) {
            $query->with('knowledgeArticles');
        }

        return UserResource::collection($query->orderBy('id')->paginate(15)->withQueryString());
    }

    public function show(User $user)
    {
        $this->authorizeAbility('view', $user);
        if ($this->include('knowledgeArticles')) {
            $user->load('knowledgeArticles');
        }

        return new UserResource($user);
    }

    public function store(StoreUserRequest $request)
    {
        $this->authorizeAbility('create', User::class);

        return (new UserResource($this->users->save($request->user(), null, $request->mappedAttributes())))->response()->setStatusCode(201);
    }

    public function replace(ReplaceUserRequest $request, User $user)
    {
        $this->authorizeAbility('replace', $user);

        return new UserResource($this->users->save($request->user(), $user, $request->mappedAttributes()));
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $this->authorizeAbility('update', $user);

        return new UserResource($this->users->save($request->user(), $user, $request->mappedAttributes()));
    }

    public function destroy(Request $request, User $user)
    {
        $this->authorizeAbility('delete', $user);
        $this->users->delete($request->user(), $user);

        return $this->ok('User deleted.');
    }
}
