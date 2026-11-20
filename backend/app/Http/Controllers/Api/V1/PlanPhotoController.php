<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\UploadPlanPhotoRequest;
use App\Models\Plan;
use App\Services\PlanPhotoService;

/** @group Plan photos */
class PlanPhotoController extends APIController
{
    public function __construct(private PlanPhotoService $photos) {}

    public function store(UploadPlanPhotoRequest $request, Plan $plan)
    {
        return $this->photos->replace($plan, $request->file('photo'), $request->user());
    }

    /** @unauthenticated */
    public function show(Plan $plan)
    {
        return response()->file($this->photos->path($plan), ['Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }
}
