<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ApiLoginController extends Controller
{
    use ApiResponses;

    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return $this->error('Invalid email or password.', 401);
        }

        $expiresAt = now()->addHours(8);

        $abilities = ['profile:read'];

        if ($user->can_manage_articles) {
            $abilities[] = 'articles:write';
            $abilities[] = 'articles:publish';
        }

        if ($user->is_manager) {
            $abilities = array_merge($abilities, [
                'user:read',
                'user:create',
                'user:update',
                'user:replace',
                'user:delete',
            ]);
        }

        $token = $user->createToken(
            'api-login',
            $abilities,
            $expiresAt,
        );

        return $this->ok('Login successful.', [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ]);
    }
}
