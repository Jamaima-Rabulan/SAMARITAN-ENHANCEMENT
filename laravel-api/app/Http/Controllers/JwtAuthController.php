<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class JwtAuthController extends Controller
{
    use ApiResponses;

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $guard = Auth::guard('api');
        $token = $guard->attempt($credentials);

        if (! $token) {
            return $this->error('Invalid email or password.', 401);
        }

        return $this->ok('Login successful.', [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $guard->factory()->getTTL() * 60,
            'user' => new UserResource($guard->user()),
        ]);
    }

    public function profile(Request $request): UserResource
    {
        return new UserResource($request->user('api'));
    }

    public function logout(): JsonResponse
    {
        Auth::guard('api')->logout();

        return $this->ok('Logged out successfully.');
    }
}
