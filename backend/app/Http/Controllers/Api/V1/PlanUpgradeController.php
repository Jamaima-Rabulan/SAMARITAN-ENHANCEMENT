<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ReviewPlanUpgradeRequest;
use App\Http\Requests\Api\V1\StorePlanUpgradeRequest;
use App\Services\PlanUpgradeService;
use Illuminate\Http\Request;

/**
 * @group Plan upgrades
 *
 * @authenticated
 */
class PlanUpgradeController extends APIController
{
    public function __construct(private PlanUpgradeService $workflow) {}

    public function index(Request $request)
    {
        return $this->workflow->index($request->user());
    }

    public function store(StorePlanUpgradeRequest $request)
    {
        return response()->json($this->workflow->request($request->user(), $request->validated()), 201);
    }

    public function review(ReviewPlanUpgradeRequest $request, int $id)
    {
        return $this->workflow->review($request->user(), $id, $request->validated());
    }
}
