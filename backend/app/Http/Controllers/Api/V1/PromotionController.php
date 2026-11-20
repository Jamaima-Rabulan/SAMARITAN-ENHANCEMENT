<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\SavePromotionRequest;
use App\Http\Resources\V1\PromotionResource;
use App\Models\Promotion;
use App\Services\PromotionService;

/** @group Promotions */
class PromotionController extends APIController
{
    public function __construct(private PromotionService $promotions) {}

    /** @unauthenticated */
    public function publicIndex()
    {
        return PromotionResource::collection(Promotion::current()->with('plan')->orderByDesc('id')->get());
    }

    public function index()
    {
        $this->authorizeAbility('viewAny', Promotion::class);

        return PromotionResource::collection(Promotion::with('plan')->orderByDesc('id')->paginate(15));
    }

    public function store(SavePromotionRequest $request)
    {
        $this->authorizeAbility('create', Promotion::class);

        return (new PromotionResource($this->promotions->save($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(SavePromotionRequest $request, Promotion $promotion)
    {
        $this->authorizeAbility('update', $promotion);

        return new PromotionResource($this->promotions->save($request->user(), $request->validated(), $promotion));
    }
}
