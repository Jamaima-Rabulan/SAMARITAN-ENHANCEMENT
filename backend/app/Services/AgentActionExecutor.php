<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AgentActionExecutor
{
    public static function execute(object $action, array $input, User $approver): array
    {
        return match ($action->tool_name) {
            'draft_assistance_request' => self::assistance($action, $input, $approver),
            'set_payment_reminder' => self::reminder($action, $input),
            'draft_overdue_reminders' => self::overdueReminders($action, $input),
        };
    }

    private static function assistance(object $action, array $in, User $approver): array
    {
        $type = DB::table('assistance_types')->where('code', $in['type_code'])->first();
        $member = DB::table('members')->where('id', $in['member_id'])->lockForUpdate()->first();
        if (! $type || ! $member) {
            throw new RuntimeException('Member or assistance type no longer exists.');
        }
        if (! BenefitEligibility::allows($member)) {
            throw new RuntimeException(BenefitEligibility::REQUIREMENT);
        }

        $amount = (float) $in['amount'];
        if ($amount <= 0) {
            throw new RuntimeException('Amount must be greater than zero.');
        }
        $ref = 'AST-'.now()->year.'-'.strtoupper(bin2hex(random_bytes(4)));
        $notes = '[Drafted by AI agent] '.($in['reason'] ?? '');
        $rid = DB::table('assistance_requests')->insertGetId([
            'reference_code' => $ref, 'member_id' => $member->id, 'type_id' => $type->id, 'amount_requested' => $amount,
            'status' => 'pending', 'request_year' => now()->year, 'notes' => $notes, 'source' => 'member_request',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('claims')->insert([
            'member_id' => $member->id, 'claim_type' => $type->code, 'source_type' => 'assistance', 'assistance_request_id' => $rid,
            'reference_code' => $ref, 'amount_requested' => $amount, 'status' => 'pending', 'submitted_at' => now(), 'notes' => $notes,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::notify('assistance_pending', 'New Assistance Request', "{$type->name} · ₱".number_format($amount, 2)." · {$ref}", null, 'manager', 'assistance_requests', $rid);
        Audit::notify('assistance_submitted', 'Assistance request submitted', "Your {$type->name} request ({$ref}) was submitted and is waiting for review.", $member->user_id, null, 'assistance_requests', $rid);

        return ['assistance_request_id' => $rid, 'reference_code' => $ref];
    }

    private static function reminder(object $action, array $in): array
    {
        $member = DB::table('members')->where('id', $in['member_id'])->first();
        $id = DB::table('payment_reminders')->insertGetId([
            'member_id' => $member->id, 'user_id' => $member->user_id, 'remind_on' => $in['remind_on'], 'note' => $in['note'] ?? null,
            'agent_action_id' => $action->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::notify('payment_reminder_set', 'Payment reminder set', 'We will remind you to pay on '.date('M j, Y', strtotime($in['remind_on'])).'.', $member->user_id, null, 'payment_reminders', $id);

        return ['payment_reminder_id' => $id];
    }

    private static function overdueReminders(object $action, array $in): array
    {
        $sent = 0;
        foreach ($in['reminders'] ?? [] as $r) {
            $uid = DB::table('members')->where('id', $r['member_id'])->value('user_id');
            if ($uid && trim((string) $r['message']) !== '') {
                Audit::notify('payment_reminder', 'Payment reminder', mb_substr($r['message'], 0, 400), $uid, null, 'members', $r['member_id']);
                $sent++;
            }
        }

        return ['notifications_sent' => $sent];
    }
}
