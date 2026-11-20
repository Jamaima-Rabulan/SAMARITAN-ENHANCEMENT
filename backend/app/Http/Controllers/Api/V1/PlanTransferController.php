<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\DecidePlanTransferRequest;
use App\Http\Requests\Api\V1\StoreBeneficiaryRequest;
use App\Http\Requests\Api\V1\StorePlanTransferRequest;
use App\Services\PlanTransferService;
use Illuminate\Http\Request;

/**
 * @group PlanTransfer
 *
 * @authenticated
 */
class PlanTransferController extends APIController
{
    public function __construct(private PlanTransferService $workflow) {}

    public function index(Request $r)
    {
        return $this->workflow->index($r);
    }

    public function beneficiary(StoreBeneficiaryRequest $r)
    {
        return response()->json($this->workflow->beneficiary($r), 201);
    }

    public function store(StorePlanTransferRequest $r)
    {
        return response()->json($this->workflow->store($r), 201);
    }

    public function decide(DecidePlanTransferRequest $r, int $id)
    {
        return $this->workflow->decide($r, $id);
    }
}
