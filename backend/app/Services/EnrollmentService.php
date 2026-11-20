<?php

namespace App\Services;

use App\Models\User;
use App\Rules\BeneficiaryShares;
use App\Rules\EnrollmentDate;
use App\Rules\LegacyPayments;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    public const MESSAGES = ['start_date.before_or_equal' => 'Date of membership cannot be in the future.', 'previous_payments.*.payment_date.before_or_equal' => 'Payment date cannot be in the future.'];

    public static function rules(bool $needsAccount, bool $staff): array
    {
        return [
            'plan_id' => 'required|integer|exists:plans,id',
            'branch_id' => 'required|integer|exists:branches,id',
            'is_legacy' => $staff ? 'sometimes|boolean' : 'prohibited',
            'start_date' => ['required_if:is_legacy,1,true', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today', new EnrollmentDate($staff)],
            'duration_months' => 'required|integer|in:36,60,120',
            'custom_monthly_amount' => 'prohibited',
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'age' => 'required|integer|min:0|max:120',
            'date_of_birth' => 'required|date|before:today',
            'gender' => 'required|in:male,female,other',
            'civil_status' => 'required|in:single,married,widowed,separated,divorced',
            'religion' => 'required|string|max:80',
            'occupation' => 'required|string|max:100',
            'educational_attainment' => 'required|string|max:100',
            'contact_info' => ($needsAccount ? 'required' : 'nullable').'|string|max:255',
            'address' => 'required|array',
            'address.*' => 'nullable|string|max:255',
            'address.street' => 'required|string|max:255',
            'address.barangay' => 'required|string|max:255',
            'address.city' => 'required|string|max:255',
            'address.province' => 'required|string|max:255',
            'address.zip_code' => 'required|digits:4',
            'beneficiaries' => ['required', 'array', 'min:1', 'max:2', new BeneficiaryShares],
            'beneficiaries.*.full_name' => 'required|string|max:200',
            'beneficiaries.*.relationship' => 'required|string|max:80',
            'beneficiaries.*.contact_phone' => ['required', 'string', 'max:25', 'regex:/^(\+?63|0)?[\s()-]*9(?:[\s()-]*[0-9]){9}$/'],
            'beneficiaries.*.share_percentage' => 'required|numeric|min:0|max:100|decimal:0,2',
            'password' => ($needsAccount ? 'required' : 'nullable').'|string|min:6|max:100',
            'secondary' => 'nullable|array',
            'secondary.full_name' => 'nullable|string|max:200',
            'secondary.relationship' => 'nullable|string|max:50',
            'secondary.contact_info' => 'nullable|string|max:255',
            'secondary.password' => 'nullable|string|min:6|max:100',
            'agreement_accepted' => 'accepted',
            'signature_data_url' => ['required', 'string', 'max:500000', 'regex:#^data:image/(png|jpeg);base64,#'],
            'agent_id' => $staff ? 'nullable|integer|exists:users,id' : 'prohibited',
            'previous_payments' => $staff ? ['nullable', 'array', 'max:240', new LegacyPayments] : 'prohibited',
            'previous_payments.*.amount' => 'required|numeric|min:1|max:9999999',
            'previous_payments.*.payment_date' => 'nullable|date|before_or_equal:today',
            'previous_payments.*.reference_number' => 'nullable|string|max:100',
            'previous_payments.*.notes' => 'nullable|string|max:255',
        ];
    }

    public static function phoneDigits(string $v): string
    {
        $d = preg_replace('/\D+/', '', $v);
        if (strlen($d) === 12 && str_starts_with($d, '63')) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 11 && str_starts_with($d, '0')) {
            $d = substr($d, 1);
        }

        return $d;
    }

    private static function contact(string $raw, string $field): array
    {
        $raw = trim($raw);
        if (str_contains($raw, '@')) {
            if (! filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([$field => 'Enter a valid email address.']);
            }

            return ['email' => strtolower($raw), 'phone' => null];
        }
        if (! preg_match('/^9\d{9}$/', self::phoneDigits($raw))) {
            throw ValidationException::withMessages([$field => 'Enter a valid email address or PH mobile number (e.g. 09171234567).']);
        }

        return ['email' => null, 'phone' => $raw];
    }

    private static function phoneTaken(string $phone, string $table, string $col): bool
    {
        $expr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$col},'-',''),' ',''),'+',''),'(',''),')','')";

        return DB::table($table)->whereRaw("{$expr} LIKE ?", ['%'.self::phoneDigits($phone)])->exists();
    }

    // $actor: null = public visitor; customer = adding plan to own account; staff = enrolling a client.
    public static function enroll(array $b, ?User $actor): array
    {
        $beneficiaryRules = array_filter(self::rules(false, false), fn ($key) => str_starts_with($key, 'beneficiaries'), ARRAY_FILTER_USE_KEY);
        Validator::make($b, $beneficiaryRules)->validate();
        $role = $actor?->roleCode();
        $staff = in_array($role, ['agent', 'manager', 'admin', 'superadmin'], true);
        $dateRules = array_intersect_key(self::rules(false, $staff), array_flip(['custom_monthly_amount', 'is_legacy', 'start_date', 'previous_payments', 'previous_payments.*.amount', 'previous_payments.*.payment_date', 'previous_payments.*.reference_number', 'previous_payments.*.notes']));
        Validator::make($b, $dateRules)->validate();
        $existing = $role === 'customer' ? $actor : null;
        $plan = DB::table('plans')->where('id', $b['plan_id'])->where('status', 'active')->first();
        if (! $plan) {
            throw ValidationException::withMessages(['plan_id' => 'Selected plan is not available.']);
        }
        if (! DB::table('branches')->where('id', $b['branch_id'])->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Selected branch is not valid.']);
        }
        $contact = ! empty($b['contact_info']) ? self::contact($b['contact_info'], 'contact_info') : ['email' => null, 'phone' => null];
        if (! $existing) {
            if ($contact['email'] && DB::table('users')->where('email', $contact['email'])->exists()) {
                throw ValidationException::withMessages(['contact_info' => 'Email already registered. Try signing in instead.']);
            }
            if ($contact['phone'] && self::phoneTaken($contact['phone'], 'user_phones', 'phone')) {
                throw ValidationException::withMessages(['contact_info' => 'Phone number already registered. Try signing in instead.']);
            }
        } elseif (DB::table('members')->where('user_id', $existing->id)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['plan_id' => 'You already have an active membership.']);
        }
        $agentId = null;
        if ($role === 'agent') {
            $agentId = $actor->id;
        } elseif (! empty($b['agent_id'])) {
            $ag = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('u.id', $b['agent_id'])->where('r.code', 'agent')->first(['u.id', 'u.branch_id']);
            if (! $ag || ($role === 'manager' && (int) $ag->branch_id !== (int) $actor->branch_id)) {
                throw ValidationException::withMessages(['agent_id' => 'Choose an agent from your branch.']);
            }
            $agentId = $ag->id;
        }
        if (in_array($role, ['manager', 'agent'], true) && (int) $b['branch_id'] !== (int) $actor->branch_id) {
            throw ValidationException::withMessages(['branch_id' => 'You can only enroll clients in your own branch.']);
        }

        return DB::transaction(function () use ($b, $actor, $role, $existing, $plan, $contact, $agentId) {
            $full = trim($b['first_name'].' '.(trim($b['middle_name'] ?? '') ? trim($b['middle_name']).' ' : '').$b['last_name']);
            if ($existing) {
                $userId = $existing->id;
            } else {
                $userId = DB::table('users')->insertGetId([
                    'role_id' => DB::table('roles')->where('code', 'customer')->value('id'),
                    'branch_id' => $b['branch_id'],
                    'email' => $contact['email'] ?? 'phone+'.self::phoneDigits((string) $contact['phone']).'@samaritan.local',
                    'password_hash' => Hash::make($b['password']), 'first_name' => $b['first_name'], 'last_name' => $b['last_name'],
                    'full_name' => $full, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($contact['phone']) {
                    DB::table('user_phones')->insert(['user_id' => $userId, 'phone' => $contact['phone'], 'is_primary' => 1]);
                }
            }
            $duration = (int) ($b['duration_months'] ?? 0) ?: (int) $plan->duration_months;
            $monthly = (float) $plan->monthly_amount;
            $total = round($monthly * $duration, 2);
            $start = $b['start_date'] ?? today()->toDateString();
            $number = PaymentService::nextMembershipNo((int) $b['branch_id']);
            $staff = in_array($role, ['agent', 'manager', 'admin', 'superadmin'], true);
            $memberId = DB::table('members')->insertGetId([
                'user_id' => $userId, 'plan_id' => $plan->id, 'agent_id' => $agentId, 'branch_id' => $b['branch_id'],
                'manager_id' => $role === 'manager' ? $actor->id : null, 'is_walk_in' => $staff && ! $agentId ? 1 : 0,
                'membership_number' => $number, 'area' => DB::table('branches')->where('id', $b['branch_id'])->value('name'),
                'status' => 'active', 'enrollment_date' => today(), 'start_date' => $start, 'monthly_amount' => $monthly,
                'custom_monthly_amount' => null, 'duration_months' => $duration,
                'total_amount' => $total, 'balance' => $total, 'next_due_date' => Carbon::parse($start)->addMonthNoOverflow()->toDateString(),
                'signature_data_url' => $b['signature_data_url'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('member_personal_info')->insert([
                'member_id' => $memberId, 'date_of_birth' => $b['date_of_birth'] ?? null, 'age' => $b['age'] ?? null, 'gender' => $b['gender'] ?? null,
                'civil_status' => $b['civil_status'] ?? null, 'occupation' => $b['occupation'] ?? null, 'education' => $b['educational_attainment'] ?? null,
                'religion' => $b['religion'] ?? null, 'nationality' => 'Filipino',
            ]);
            $a = array_filter($b['address'] ?? []);
            if ($a) {
                DB::table('addresses')->insert(['owner_type' => 'member', 'owner_id' => $memberId, 'address_type' => 'home', 'street' => $a['street'] ?? null,
                    'barangay' => $a['barangay'] ?? null, 'city' => $a['city'] ?? null, 'province' => $a['province'] ?? null, 'zip_code' => $a['zip_code'] ?? null,
                    'is_primary' => 1, 'created_at' => now()]);
            }
            foreach (array_values($b['beneficiaries']) as $i => $bf) {
                DB::table('beneficiaries')->insert(['member_id' => $memberId, 'full_name' => $bf['full_name'], 'relationship' => $bf['relationship'] ?? null,
                    'contact_phone' => $bf['contact_phone'] ?? null, 'share_percentage' => $bf['share_percentage'], 'is_primary' => $i === 0 ? 1 : 0, 'created_at' => now()]);
            }
            $s = $b['secondary'] ?? [];
            if (! empty($s['full_name']) && ! empty($s['password']) && ! empty($s['contact_info'])) {
                $sc = self::contact($s['contact_info'], 'secondary.contact_info');
                $taken = ($sc['email'] && (DB::table('users')->where('email', $sc['email'])->exists() || DB::table('secondary_accounts')->where('email', $sc['email'])->exists()))
                    || ($sc['phone'] && self::phoneTaken($sc['phone'], 'secondary_accounts', 'phone'));
                if (! $taken) {
                    DB::table('secondary_accounts')->insert(['user_id' => $userId, 'email' => $sc['email'] ?? 'phone+'.self::phoneDigits((string) $sc['phone']).'@samaritan.secondary.local',
                        'password_hash' => Hash::make($s['password']), 'full_name' => $s['full_name'], 'phone' => $sc['phone'], 'relationship' => $s['relationship'] ?? null,
                        'has_access' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            PaymentService::generateSchedule($memberId);
            $imported = 0;
            foreach ($b['previous_payments'] ?? [] as $p) {
                PaymentService::recordPaid(
                    $memberId,
                    (float) $p['amount'],
                    'cash',
                    $actor?->id,
                    $p['payment_date'] ?? null,
                    $p['reference_number'] ?? null,
                    '[Ledger import] '.($p['notes'] ?? 'Previously paid on paper ledger'),
                    true
                );
                $imported++;
            }
            Audit::log(
                $actor ?? (object) ['id' => $userId, 'email' => $contact['email'], 'role' => 'customer'],
                'enroll',
                'members',
                $memberId,
                null,
                ['plan' => $plan->name, 'name' => $full, 'by' => $role ?? 'public', 'ledger_payments' => $imported]
            );
            foreach (['admin', 'superadmin'] as $r) {
                Audit::notify('new_client', 'New Client Application', "{$full} enrolled in {$plan->name} (₱".number_format($monthly, 2).'/mo)', null, $r, 'members', $memberId);
            }

            return ['user_id' => $userId, 'member_id' => $memberId, 'membership_number' => $number, 'ledger_payments_imported' => $imported, 'full_name' => $full];
        });
    }
}
