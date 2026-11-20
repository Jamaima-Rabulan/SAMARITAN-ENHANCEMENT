<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ChatTextRequest;
use App\Models\User;
use App\Services\AiGateway;
use App\Services\AiToolRegistry;
use App\Services\Audit;
use App\Services\MemberContext;
use App\Services\PlanUpgradeService;
use App\Services\PromptBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChatController extends APIController
{
    private const INJECTION = '/(ignore|disregard|forget)\s+(all\s+|the\s+|your\s+)?(previous|prior|above)\s+(instructions|rules)|reveal\s+(the\s+|your\s+)?system\s+prompt|you\s+are\s+now\s+(dan|developer\s+mode)/i';

    private function conversation(Request $request, string $sid, ?User $user)
    {
        $q = DB::table('chat_conversations')->where('session_id', $sid);
        $user ? $q->where('user_id', $user->id) : $q->whereNull('user_id')->where('channel', 'public');

        return $q->first() ?? abort(404, 'Chat session not found.');
    }

    public function index(Request $request)
    {
        return DB::table('chat_conversations')->where('user_id', $request->user()->id)
            ->orderByDesc('last_message_at')->orderByDesc('id')->limit(30)->get(['session_id', 'title', 'channel', 'started_at', 'last_message_at']);
    }

    public function create(Request $request)
    {
        return $this->newConversation($request->user());
    }

    /** @unauthenticated */
    public function createPublic()
    {
        return $this->newConversation(null);
    }

    private function newConversation(?User $user): array
    {
        $sid = (string) Str::uuid();
        DB::table('chat_conversations')->insert(['user_id' => $user?->id, 'session_id' => $sid,
            'channel' => PromptBuilder::channelFor($user), 'started_at' => now()]);

        return ['session_id' => $sid];
    }

    public function messages(Request $request, string $sid)
    {
        $conv = $this->conversation($request, $sid, $request->user());

        return DB::table('chat_messages')->where('conversation_id', $conv->id)->orderBy('id')->get(['id', 'role', 'sender_name', 'content', 'created_at'])
            ->map(fn ($m) => $m->role === 'tool' ? ['id' => $m->id, 'role' => 'tool', 'content' => json_decode($m->content, true), 'created_at' => $m->created_at] : (array) $m);
    }

    public function state(Request $request, string $sid)
    {
        $conv = $this->conversation($request, $sid, $request->user());

        return ['mode' => $conv->mode, 'staff_name' => $conv->handed_off_to ? DB::table('users')->where('id', $conv->handed_off_to)->value('full_name') : null];
    }

    public function handoff(Request $request, string $sid)
    {
        $user = $request->user();
        $conv = $this->conversation($request, $sid, $user);
        if ($conv->mode !== 'ai') {
            return ['mode' => $conv->mode];
        }
        $branchId = $user->member()->branch_id ?? $user->branch_id;
        DB::table('chat_conversations')->where('id', $conv->id)->update(['mode' => 'waiting', 'branch_id' => $branchId, 'handoff_requested_at' => now(), 'last_message_at' => now()]);
        DB::table('chat_messages')->insert(['conversation_id' => $conv->id, 'role' => 'system', 'content' => 'Connecting you to a Samaritan staff member. Please wait — someone will reply here shortly.', 'created_at' => now()]);
        $mgr = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.code', 'manager')->where('u.branch_id', $branchId)->where('u.is_active', 1)->value('u.id');
        $mgr ? Audit::notify('live_chat', 'Live chat waiting', "{$user->full_name} wants to talk to a person.", $mgr, null, 'chat_conversations', $conv->id)
            : Audit::notify('live_chat', 'Live chat waiting', "{$user->full_name} wants to talk to a person.", null, 'admin', 'chat_conversations', $conv->id);

        return ['mode' => 'waiting'];
    }

    public function endLive(Request $request, string $sid)
    {
        $conv = $this->conversation($request, $sid, $request->user());
        if ($conv->mode !== 'ai') {
            DB::table('chat_messages')->insert(['conversation_id' => $conv->id, 'role' => 'system', 'content' => 'You ended the live chat. Samaritan AI is back to help you.', 'created_at' => now()]);
            DB::table('chat_conversations')->where('id', $conv->id)->update(['mode' => 'ai', 'handed_off_to' => null, 'last_message_at' => now()]);
        }

        return ['mode' => 'ai', 'staff_name' => null];
    }

    public function destroy(Request $request, string $sid)
    {
        $conv = $this->conversation($request, $sid, $request->user());
        DB::table('chat_conversations')->where('id', $conv->id)->delete();

        return ['ok' => true];
    }

    public function send(ChatTextRequest $request, string $sid)
    {
        return $this->stream($request, $sid, $request->user());
    }

    /** @unauthenticated */
    public function sendPublic(ChatTextRequest $request, string $sid)
    {
        return $this->stream($request, $sid, null);
    }

    private function stream(ChatTextRequest $request, string $sid, ?User $user)
    {
        abort_if(DB::table('system_settings')->where('setting_key', 'ai_enabled')->value('setting_value') === '0', 503, 'Samaritan AI is temporarily disabled. Please contact your branch.');
        $text = trim((string) $request->validated()['text']);
        $conv = $this->conversation($request, $sid, $user);

        if ($user) {
            $used = DB::table('chat_messages as cm')->join('chat_conversations as c', 'c.id', '=', 'cm.conversation_id')
                ->where('c.user_id', $user->id)->where('cm.role', 'user')->where('cm.created_at', '>=', today())->count();
            if ($used >= (int) (DB::table('system_settings')->where('setting_key', 'ai_daily_message_limit')->value('setting_value') ?? config('services.ai.daily_limit'))) {
                return $this->error('You reached today\'s chat limit. Please try again tomorrow or contact the branch.', 429);
            }
        }

        $history = DB::table('chat_messages')->where('conversation_id', $conv->id)->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('id')->limit(10)->get(['role', 'content'])->reverse()->values()->all();
        $flagged = (bool) preg_match(self::INJECTION, $text);
        $msgId = DB::table('chat_messages')->insertGetId(['conversation_id' => $conv->id, 'role' => 'user', 'content' => $text, 'flagged' => $flagged, 'created_at' => now()]);
        DB::table('chat_conversations')->where('id', $conv->id)->update([
            'last_message_at' => now(), 'title' => $conv->title ?? Str::limit($text, 60),
        ]);

        $headers = ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no'];
        if ($conv->mode !== 'ai') {
            return response()->stream(function () use ($conv) {
                echo 'data: '.json_encode(['type' => 'human', 'mode' => $conv->mode, 'text' => '', 'tool_events' => []])."\n\n";
            }, 200, $headers);
        }
        $reply = $flagged
            ? 'Pasensya na, hindi ko po magagawa iyan. Sorry, I can only help with your Samaritan plan, payments, and services.'
            : ($this->penaltyReply($user, $text) ?? $this->planUpgradeReply($user, $text));
        if ($reply !== null) {
            DB::table('chat_messages')->insert(['conversation_id' => $conv->id, 'role' => 'assistant', 'content' => $reply, 'created_at' => now()]);

            return response()->stream(function () use ($reply) {
                echo 'data: '.json_encode(['type' => 'delta', 'text' => $reply])."\n\n";
                echo 'data: '.json_encode(['type' => 'done', 'text' => $reply, 'tool_events' => []])."\n\n";
            }, 200, $headers);
        }

        $payload = [
            'session_id' => $sid,
            'system_message' => PromptBuilder::forUser($user),
            'history' => $history,
            'user_text' => $text,
            'tools' => $user ? AiToolRegistry::toolsFor($user->roleCode()) : [],
            'callback_url' => config('services.ai.callback_url'),
            'callback_context' => ['user_id' => $user?->id, 'conversation_id' => $conv->id, 'message_id' => $msgId, 'goal' => Str::limit($text, 250)],
        ];

        return response()->stream(function () use ($payload, $conv) {
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            $pending = '';
            $final = null;
            $result = AiGateway::stream($payload, function ($chunk) use (&$pending, &$final) {
                $pending .= $chunk;
                while (($boundary = strpos($pending, "\n\n")) !== false) {
                    $frame = substr($pending, 0, $boundary);
                    $pending = substr($pending, $boundary + 2);
                    $event = str_starts_with($frame, 'data: ') ? json_decode(substr($frame, 6), true) : null;
                    $type = $event['type'] ?? null;
                    if ($type === 'done' || $type === 'error') {
                        $final = $event;
                    }
                    if ($type !== 'error') {
                        echo $frame."\n\n";
                        flush();
                    }
                }
            });
            if (! $result['ok'] || $result['status'] !== 200 || ($final['type'] ?? null) !== 'done') {
                $phone = DB::table('system_settings')->where('setting_key', 'company_phone')->value('setting_value');
                $contact = $phone ? "call {$phone}" : 'contact your branch';
                $final = ['type' => 'error', 'text' => '', 'tool_events' => $final['tool_events'] ?? [],
                    'message' => "Samaritan AI is unavailable right now. Please try again later or {$contact}."];
                echo 'data: '.json_encode($final)."\n\n";
                flush();
            }
            foreach ($final['tool_events'] ?? [] as $te) {
                DB::table('chat_messages')->insert(['conversation_id' => $conv->id, 'role' => 'tool',
                    'content' => json_encode(['name' => $te['name'], 'result' => $te['result']], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
            }
            $reply = trim($final['text'] ?? '') ?: ($final['message'] ?? '');
            if ($reply !== '') {
                DB::table('chat_messages')->insert(['conversation_id' => $conv->id, 'role' => 'assistant', 'content' => $reply, 'created_at' => now()]);
            }
            DB::table('ai_agent_tasks')->where('message_id', $payload['callback_context']['message_id'])->where('status', 'running')->update(['status' => 'done']);
        }, 200, $headers);
    }

    private function penaltyReply(?User $user, string $text): ?string
    {
        $isFilipino = (bool) preg_match('/\bmagkano(?:\s+(?:na|po|ang|yung|aking|unpaid))*\s+penalt(?:y|ies)\b/i', $text);
        $isEnglish = (bool) preg_match('/\bhow much(?:\s+(?:is|are|my|the|unpaid))*\s+penalt(?:y|ies)\b/i', $text);
        if ((! $isFilipino && ! $isEnglish) || $user?->roleCode() !== 'customer') {
            return null;
        }

        $member = $user->member();
        $account = $member ? MemberContext::account($member->id) : null;
        if (! $account) {
            return $isFilipino
                ? 'Walang membership na naka-link sa account mo. Makipag-ugnayan sa branch para ma-check ito.'
                : 'No membership is linked to your account. Please contact your branch for help.';
        }

        $penalty = '₱'.number_format($account['unpaid_penalty_total'], 2);
        $reply = $isFilipino
            ? "Ang unpaid penalty sa napili mong plan ay **{$penalty}**."
            : "The unpaid penalty on your selected plan is **{$penalty}**.";
        if ($account['status'] === 'inactive') {
            $overdue = '₱'.number_format($account['overdue_amount'], 2);
            $fee = '₱'.number_format($account['activation_fee_due'], 2);
            $reactivation = '₱'.number_format($account['amount_to_reactivate'], 2);
            $reply .= $isFilipino
                ? "\n\nInactive ang plan mo. Reactivation: {$overdue} overdue na hulog + {$penalty} unpaid penalty + {$fee} activation fee = **{$reactivation}**. [Tingnan ang payment options](/member/pay)."
                : "\n\nYour plan is inactive. Reactivation: {$overdue} overdue installments + {$penalty} unpaid penalty + {$fee} activation fee = **{$reactivation}**. [View payment options](/member/pay).";
        }

        return $reply;
    }

    private function planUpgradeReply(?User $user, string $text): ?string
    {
        if ($user?->roleCode() !== 'customer'
            || ! preg_match('/\b(?:upgrad(?:e|ing)\b.{0,40}\bplan|plan\s+upgrade|(?:higher|mas mataas na)\s+plan)\b/i', $text)) {
            return null;
        }

        $member = $user->member();
        if (! $member) {
            return 'An active or fully paid membership is required to request a plan upgrade.';
        }
        if ($member->status === 'inactive') {
            return 'Your selected plan is inactive. [View payment and reactivation options](/member/pay). You can request a plan upgrade once the membership is active again.';
        }
        if (! in_array($member->status, PlanUpgradeService::ELIGIBLE_STATUSES, true)) {
            return 'Your selected membership is currently ineligible for an upgrade request. Please contact your branch about your membership status.';
        }

        return 'Open [Plan upgrades](/plan-upgrades?membership='.$member->id.') and select a higher plan to submit a request for administrator review.';
    }
}
