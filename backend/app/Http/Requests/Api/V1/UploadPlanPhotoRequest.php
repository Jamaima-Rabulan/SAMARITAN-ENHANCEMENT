<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Support\Facades\Gate;

class UploadPlanPhotoRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return Gate::allows('administration.access', [['admin', 'superadmin']]);
    }

    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000']];
    }
}
