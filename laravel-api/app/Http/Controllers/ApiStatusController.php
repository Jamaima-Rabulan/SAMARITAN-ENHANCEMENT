<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;

class ApiStatusController extends Controller
{
    use ApiResponses;

    public function index(): JsonResponse
    {
        return $this->ok('API is working');
    }
}
