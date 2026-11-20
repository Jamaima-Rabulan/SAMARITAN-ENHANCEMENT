<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreServiceScheduleRequest;
use App\Http\Requests\Api\V1\UpdateServiceScheduleRequest;
use App\Services\ServiceScheduleService;
use Illuminate\Http\Request;

/**
 * @group ServiceSchedule
 *
 * @authenticated
 */
class ServiceScheduleController extends APIController
{
    public function __construct(private ServiceScheduleService $workflow) {}

    public function index(Request $r)
    {
        return $this->workflow->index($r);
    }

    public function lookups(Request $r)
    {
        return $this->workflow->lookups($r);
    }

    public function store(StoreServiceScheduleRequest $r)
    {
        return response()->json($this->workflow->store($r), 201);
    }

    public function update(UpdateServiceScheduleRequest $r, int $id)
    {
        return $this->workflow->update($r, $id);
    }
}
