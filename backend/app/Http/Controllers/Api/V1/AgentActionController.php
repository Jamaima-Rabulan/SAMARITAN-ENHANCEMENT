<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\DecideAgentActionRequest;
use App\Models\User;
use App\Services\AgentActionExecutor;
use App\Services\AiToolRegistry;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgentActionController extends APIController
{
    public function tool(Request $request)
    {
        if (! hash_equals((string) config('services.ai.secret'), (string) $request->header('X-AI-Secret'))) {
            return $this->error('Unauthorized.', 401);
        }
        $user = User::find($request->input('user_id'));
        if (! $user) {
            return ['error' => 'Tools need a logged-in user.'];
        }
        try {
            return AiToolRegistry::dispatch(
                $user,
                (string) $request->input('name'),
                (array) $request->input('arguments', []),
                $request->only(['conversation_id', 'message_id', 'goal'])
            );
        } catch (\Throwable $e) {
            report($e);

            return ['error' => 'The tool failed: '.$e->getMessage()];
        }
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $q = DB::table('ai_agent_actions as a')->join('users as u', 'u.id', '=', 'a.requested_by')
            ->leftJoin('users as d', 'd.id', '=', 'a.approved_by')->join('ai_agent_tasks as t', 't.id', '=', 'a.task_id')
            ->select('a.*', 'u.full_name as requested_by_name', 'd.full_name as decided_by_name', 't.goal')
            ->orderByRaw("a.status = 'proposed' DESC")->orderByDesc('a.id');
        if (! $user->isStaffApprover()) {
            $q->where('a.requested_by', $user->id);
        }
        if ($request->filled('status')) {
            $q->where('a.status', $request->query('status'));
        }

        return $q->limit(100)->get()->map(function ($a) {
            $a->input_json = json_decode($a->input_json, true);
            $a->result_json = $a->result_json ? json_decode($a->result_json, true) : null;

            return $a;
        });
    }

    public function counts()
    {
        return DB::table('ai_agent_actions')->groupBy('status')->selectRaw('status, COUNT(*) c')->pluck('c', 'status');
    }

    private function pending(int $id): object
    {
        $a = DB::table('ai_agent_actions')->where('id', $id)->lockForUpdate()->first() ?? abort(404, 'Draft not found.');
        abort_if($a->status !== 'proposed', 409, 'This draft was already decided.');

        return $a;
    }

    public function approve(DecideAgentActionRequest $request, int $id)
    {
        $data = $request->validated();
        $user = $request->user();

        return DB::transaction(function () use ($id, $data, $user) {
            $a = $this->pending($id);
            $input = json_decode($a->input_json, true);
            if (! empty($data['input'])) {
                $input = $this->mergeEdits($a->tool_name, $input, $data['input']);
            }
            try {
                $result = AgentActionExecutor::execute($a, $input, $user);
                $status = 'executed';
            } catch (\Throwable $e) {
                $result = ['error' => $e->getMessage()];
                $status = 'failed';
            }
            $summary = $a->tool_name === 'draft_assistance_request'
                ? preg_replace('/₱[\d,.]+/u', '₱'.number_format((float) $input['amount'], 2), $a->summary) : $a->summary;
            DB::table('ai_agent_actions')->where('id', $id)->update([
                'status' => $status, 'input_json' => json_encode($input), 'summary' => $summary, 'result_json' => json_encode($result),
                'approved_by' => $user->id, 'decision_note' => $data['note'] ?? null, 'decided_at' => now(), 'updated_at' => now(),
            ]);
            $this->closeTask($a->task_id);
            Audit::log($user, 'ai_agent_approve', 'ai_agent_actions', $id, ['input' => json_decode($a->input_json, true)], ['input' => $input, 'status' => $status, 'result' => $result]);

            return ['id' => $id, 'status' => $status, 'result' => $result];
        });
    }

    public function reject(DecideAgentActionRequest $request, int $id)
    {
        $data = $request->validated();
        $user = $request->user();

        return DB::transaction(function () use ($id, $data, $user) {
            $a = $this->pending($id);
            DB::table('ai_agent_actions')->where('id', $id)->update([
                'status' => 'rejected', 'approved_by' => $user->id, 'decision_note' => $data['note'] ?? null,
                'decided_at' => now(), 'updated_at' => now(),
            ]);
            $this->closeTask($a->task_id);
            Audit::log($user, 'ai_agent_reject', 'ai_agent_actions', $id, null, ['note' => $data['note'] ?? null]);
            if ($a->requested_role === 'customer') {
                Audit::notify('ai_agent_rejected', 'AI draft not approved', $a->summary.($data['note'] ?? '' ? ' — '.$data['note'] : ''), $a->requested_by, null, 'ai_agent_actions', $id);
            }

            return ['id' => $id, 'status' => 'rejected'];
        });
    }

    private function mergeEdits(string $tool, array $input, array $edits): array
    {
        return match ($tool) {
            'draft_assistance_request' => array_merge($input, array_intersect_key($edits, array_flip(['amount', 'reason']))),
            'set_payment_reminder' => array_merge($input, array_intersect_key($edits, array_flip(['remind_on', 'note']))),
            'draft_overdue_reminders' => ['reminders' => collect($input['reminders'])->map(function ($r) use ($edits) {
                $edit = collect($edits['reminders'] ?? [])->firstWhere('member_id', $r['member_id']);

                return $edit ? array_merge($r, ['message' => mb_substr((string) $edit['message'], 0, 400)]) : $r;
            })->filter(fn ($r) => ! in_array($r['member_id'], $edits['remove_member_ids'] ?? [], true))->values()->all()],
            default => $input,
        };
    }

    private function closeTask(int $taskId): void
    {
        if (! DB::table('ai_agent_actions')->where('task_id', $taskId)->where('status', 'proposed')->exists()) {
            DB::table('ai_agent_tasks')->where('id', $taskId)->update(['status' => 'done', 'updated_at' => now()]);
        }
    }
}
