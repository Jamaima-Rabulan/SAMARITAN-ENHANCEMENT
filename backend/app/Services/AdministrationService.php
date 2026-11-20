<?php

namespace App\Services;

use App\Http\Requests\Api\V1\AuditSearchRequest;
use App\Http\Requests\Api\V1\ResetTwoFactorRequest;
use App\Http\Requests\Api\V1\SaveAccountRequest;
use App\Http\Requests\Api\V1\SaveBranchRequest;
use App\Http\Requests\Api\V1\SavePlanRequest;
use App\Http\Requests\Api\V1\SaveSettingsRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class AdministrationService
{
    private function allow(Request $r, array $roles = ['superadmin']): void
    {
        Gate::authorize('administration.access', [$roles]);
    }

    public function lookups(Request $r)
    {
        $this->allow($r, ['admin', 'superadmin']);

        return ['plans' => Plan::query()->orderBy('name')->get(['id', 'name']), 'roles' => DB::table('roles')->get(['id', 'code', 'name']), 'branches' => Branch::query()->toBase()->get(['id', 'name']),
            'managers' => User::query()->toBase()->from('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.code', 'manager')->where('u.is_active', 1)->get(['u.id', 'u.full_name'])];
    }

    public function users(Request $r)
    {
        $this->allow($r);

        return User::query()->toBase()->from('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->select('u.id', 'u.first_name', 'u.last_name', 'u.full_name', 'u.email', 'u.role_id', 'r.code as role', 'u.branch_id', 'u.is_active')->orderBy('u.id')->get();
    }

    public function saveUser(SaveAccountRequest $r, ?int $id = null)
    {
        $this->allow($r);
        $d = $r->validated();
        $d['email'] = strtolower(trim($d['email']));
        $d['full_name'] = trim($d['first_name'].' '.$d['last_name']);
        if (! empty($d['password'])) {
            $d['password_hash'] = Hash::make($d['password']);
        } unset($d['password']);

        return DB::transaction(function () use ($r, $d, $id) {
            $old = $id ? User::query()->toBase()->where('id', $id)->lockForUpdate()->first() : null;
            if ($id) {
                abort_unless($old, 404);
            }
            if ($id === $r->user()->id) {
                abort_if(! $d['is_active'] || (int) $d['role_id'] !== (int) $old->role_id, 422, 'You cannot disable or change your own role.');
            }
            if ($old && DB::table('roles')->where('id', $old->role_id)->value('code') === 'superadmin' && (! $d['is_active'] || (int) $d['role_id'] !== (int) $old->role_id)) {
                $active = User::query()->toBase()->where('role_id', $old->role_id)->where('is_active', 1)->lockForUpdate()->get();
                abort_if($active->count() <= 1, 422, 'Keep at least one active super administrator.');
            }
            if ($id) {
                User::query()->toBase()->where('id', $id)->update($d + ['auth_version' => DB::raw('auth_version+1')]);
                DB::table('sessions')->where('user_id', $id)->delete();
            } else {
                $id = User::query()->toBase()->insertGetId($d);
            }
            $safe = $d;
            unset($safe['password_hash']);
            Audit::log($r->user(), $old ? 'user_update' : 'user_create', 'users', $id, null, $safe);

            return ['id' => $id];
        });
    }

    public function resetTwoFactor(ResetTwoFactorRequest $r, int $id)
    {
        $this->allow($r);
        $d = $r->validated();
        abort_unless(Hash::check($d['password'], $r->user()->password_hash), 422, 'Your password is incorrect.');
        abort_unless(User::query()->toBase()->where('id', $id)->exists(), 404);
        DB::transaction(function () use ($r, $id) {
            DB::table('two_factor_secrets')->where('user_id', $id)->delete();
            DB::table('auth_challenges')->where('user_id', $id)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();
            User::query()->toBase()->where('id', $id)->increment('auth_version');
            Audit::log($r->user(), 'two_factor_reset', 'users', $id);
        });

        return ['ok' => true];
    }

    public function branches(Request $r)
    {
        $this->allow($r);

        return Branch::query()->toBase()->orderBy('id')->get();
    }

    public function saveBranch(SaveBranchRequest $r, ?int $id = null)
    {
        $this->allow($r);
        $d = $r->validated();

        return DB::transaction(function () use ($r, $d, $id) {
            if ($id) {
                abort_unless(Branch::query()->toBase()->where('id', $id)->exists(), 404);
            }
            if (! empty($d['manager_id'])) {
                $manager = User::findOrFail($d['manager_id']);
                abort_unless($manager->roleCode() === 'manager' && $manager->is_active, 422, 'Select an active branch manager.');
                abort_if(Branch::query()->toBase()->where('manager_id', $manager->id)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'This manager is already assigned to another branch.');
            }
            if ($id) {
                Branch::query()->toBase()->where('id', $id)->update($d);
            } else {
                $id = Branch::query()->toBase()->insertGetId($d + ['created_by' => $r->user()->id]);
            }
            if (! empty($d['manager_id'])) {
                User::query()->toBase()->where('id', $d['manager_id'])->update(['branch_id' => $id, 'auth_version' => DB::raw('auth_version+1')]);
            }
            Audit::log($r->user(), 'branch_save', 'branches', $id, null, $d);

            return ['id' => $id];
        });
    }

    public function plans(Request $r)
    {
        $this->allow($r, ['admin', 'superadmin']);

        return Plan::query()->toBase()->orderBy('id')->get();
    }

    public function savePlan(SavePlanRequest $r, ?int $id = null)
    {
        $this->allow($r, ['admin', 'superadmin']);
        $d = $r->validated();
        if ($id) {
            abort_unless(Plan::query()->toBase()->where('id', $id)->exists(), 404);
            Plan::query()->toBase()->where('id', $id)->update($d);
        } else {
            $id = Plan::query()->toBase()->insertGetId($d);
        }
        Audit::log($r->user(), 'plan_save', 'plans', $id, null, $d);

        return ['id' => $id];
    }

    public function settings(Request $r)
    {
        $this->allow($r);

        return SystemSetting::query()->toBase()->whereIn('setting_key', $this->settingKeys())->pluck('setting_value', 'setting_key');
    }

    public static function settingKeys(): array
    {
        return ['company_name', 'company_address', 'company_phone', 'gcash_number', 'gcash_name', 'paymaya_number', 'paymaya_name', 'bank_name', 'bank_account_number', 'bank_account_name', 'late_penalty_amount', 'late_penalty_threshold_months', 'activation_fee_amount', 'reminder_days_before', 'ai_enabled', 'ai_daily_message_limit'];
    }

    public function saveSettings(SaveSettingsRequest $r)
    {
        $this->allow($r);
        $d = $r->validated();
        DB::transaction(function () use ($d, $r) {
            foreach ($d as $k => $v) {
                SystemSetting::query()->toBase()->updateOrInsert(['setting_key' => $k], ['setting_value' => $v]);
            } Audit::log($r->user(), 'settings_update', 'system_settings', 0, null, $d);
        });

        return ['ok' => true];
    }

    public function audit(AuditSearchRequest $r)
    {
        $this->allow($r);
        $d = $r->validated();

        return AuditLog::query()->toBase()->when($d['user'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('user_email', 'like', '%'.$v.'%')->orWhere('user_id', $v)))
            ->when($d['action'] ?? null, fn ($q, $v) => $q->where('action', 'like', '%'.$v.'%'))->when($d['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($d['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))->orderByDesc('id')->paginate(50);
    }
}
