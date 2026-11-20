<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\AuditSearchRequest;
use App\Http\Requests\Api\V1\ResetTwoFactorRequest;
use App\Http\Requests\Api\V1\SaveAccountRequest;
use App\Http\Requests\Api\V1\SaveBranchRequest;
use App\Http\Requests\Api\V1\SavePlanRequest;
use App\Http\Requests\Api\V1\SaveSettingsRequest;
use App\Services\AdministrationService;
use Illuminate\Http\Request;

/**
 * @group Administration
 *
 * @authenticated
 */
class AdministrationController extends APIController
{
    public function __construct(private AdministrationService $workflow) {}

    public function lookups(Request $r)
    {
        return $this->workflow->lookups($r);
    }

    public function users(Request $r)
    {
        return $this->workflow->users($r);
    }

    public function saveUser(SaveAccountRequest $r, ?int $id = null)
    {
        return response()->json($this->workflow->saveUser($r, $id), $id === null ? 201 : 200);
    }

    public function resetTwoFactor(ResetTwoFactorRequest $r, int $id)
    {
        return $this->workflow->resetTwoFactor($r, $id);
    }

    public function branches(Request $r)
    {
        return $this->workflow->branches($r);
    }

    public function saveBranch(SaveBranchRequest $r, ?int $id = null)
    {
        return response()->json($this->workflow->saveBranch($r, $id), $id === null ? 201 : 200);
    }

    public function plans(Request $r)
    {
        return $this->workflow->plans($r);
    }

    public function savePlan(SavePlanRequest $r, ?int $id = null)
    {
        return response()->json($this->workflow->savePlan($r, $id), $id === null ? 201 : 200);
    }

    public function settings(Request $r)
    {
        return $this->workflow->settings($r);
    }

    public function saveSettings(SaveSettingsRequest $r)
    {
        return $this->workflow->saveSettings($r);
    }

    public function audit(AuditSearchRequest $r)
    {
        return $this->workflow->audit($r);
    }
}
