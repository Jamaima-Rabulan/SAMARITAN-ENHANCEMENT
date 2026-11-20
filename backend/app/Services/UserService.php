<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function save(User $actor, ?User $target, array $attributes): User
    {
        return DB::transaction(function () use ($actor, $target, $attributes) {
            $new = $target === null;
            $target ??= new User;
            $before = $target->getAttributes();
            $target->fill($attributes);
            $target->full_name = trim($target->first_name.' '.$target->last_name);
            if (! $new) {
                $target->auth_version = (int) $target->auth_version + 1;
            }
            $target->save();
            $safe = array_diff_key($attributes, ['password_hash' => true]);
            unset($before['password_hash']);
            Audit::log($actor, $new ? 'user_create' : 'user_update', 'users', $target->id, $before, $safe);

            return $target->fresh();
        });
    }

    public function delete(User $actor, User $target): void
    {
        DB::transaction(function () use ($actor, $target) {
            // Financial/member history must not be removed by deleting its account.
            abort_if($target->memberships()->exists() || $target->knowledgeArticles()->exists(), 409, 'This account has related records. Disable it instead.');
            try {
                $target->delete();
            } catch (QueryException $e) {
                if (str_starts_with((string) $e->getCode(), '23')) {
                    abort(409, 'This account has related records. Disable it instead.');
                }
                throw $e;
            }
            Audit::log($actor, 'user_delete', 'users', $target->id);
        });
    }
}
