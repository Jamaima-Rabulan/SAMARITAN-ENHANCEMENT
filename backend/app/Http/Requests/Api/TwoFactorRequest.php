<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\V1\BaseApiRequest;

class TwoFactorRequest extends BaseApiRequest
{
    public function rules(): array
    {
        return ['challenge' => 'required|string|size:64', 'code' => 'required|string|max:32'];
    }
}
