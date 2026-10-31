<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ApiLogoutController extends Controller
{
    use ApiResponses;

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return $this->error('A personal access token is required.', 401);
        }

        $token->delete();

        return $this->ok('Logged out successfully.');
    }
}
