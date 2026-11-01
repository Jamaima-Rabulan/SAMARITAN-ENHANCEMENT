<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReplaceUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\ManagedUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return ManagedUserResource::collection(
            User::query()->orderBy('id')->paginate(15)
        );
    }

    public function show(User $user): ManagedUserResource
    {
        Gate::authorize('view', $user);

        return new ManagedUserResource($user);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = new User;

        $this->saveUser($user, $request->validated());

        return (new ManagedUserResource($user))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateUserRequest $request,
        User $user
    ): ManagedUserResource {
        $this->saveUser($user, $request->validated());

        return new ManagedUserResource($user);
    }

    public function replace(
        ReplaceUserRequest $request,
        User $user
    ): ManagedUserResource {
        $this->saveUser($user, $request->validated());

        return new ManagedUserResource($user);
    }

    public function destroy(User $user): Response
    {
        Gate::authorize('delete', $user);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function saveUser(User $user, array $attributes): void
    {
        DB::transaction(function () use ($user, $attributes): void {
            $user->forceFill($attributes);

            $revokeTokens = $user->isDirty([
                'email',
                'password',
                'is_manager',
                'can_manage_articles',
            ]);

            $user->saveOrFail();

            if ($revokeTokens) {
                $user->tokens()->delete();
            }
        });
    }
}
