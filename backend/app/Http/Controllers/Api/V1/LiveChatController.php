<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ChatTextRequest;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiveChatController extends APIController
{
    private function scoped(Request $request)
    {
        $u = $request->user();

        return DB::table('chat_conversations as c')->join('users as u', 'u.id', '=', 'c.user_id')->leftJoin('users as s', 's.id', '=', 'c.handed_off_to')
            ->leftJoin('branches as b', 'b.id', '=', 'c.branch_id')->whereIn('c.mode', ['waiting', 'human'])
            ->when($u->roleCode() === 'manager', fn ($q) => $q->where('c.branch_id', $u->branch_id));
    }

    public function index(Request $request)
    {
        return $this->scoped($request)->orderByRaw("c.mode = 'waiting' DESC")->orderByDesc('c.last_message_at')
            ->get(['c.id', 'c.session_id', 'c.mode', 'c.title', 'c.handoff_requested_at', 'c.last_message_at', 'u.full_name as member_name', 's.full_name as staff_name', 'b.name as branch_name']);
    }

    public function count(Request $request)
    {
        return ['waiting' => $this->scoped($request)->where('c.mode', 'waiting')->count(), 'open' => $this->scoped($request)->count()];
    }

    private function conv(Request $request, int $id)
    {
        return $this->scoped($request)->where('c.id', $id)->first(['c.*', 'u.full_name as member_name']) ?? abort(404, 'Live chat not found or already ended.');
    }

    public function messages(Request $request, int $id)
    {
        $c = $this->conv($request, $id);

        return ['conversation' => $c, 'messages' => DB::table('chat_messages')->where('conversation_id', $id)->where('role', '!=', 'tool')->orderBy('id')->get(['id', 'role', 'sender_name', 'content', 'created_at'])];
    }

    public function reply(ChatTextRequest $request, int $id)
    {
        $text = trim($request->validated()['text']);
        $c = $this->conv($request, $id);
        $u = $request->user();
        DB::table('chat_messages')->insert(['conversation_id' => $id, 'role' => 'staff', 'sender_name' => $u->full_name, 'content' => $text, 'created_at' => now()]);
        DB::table('chat_conversations')->where('id', $id)->update(['mode' => 'human', 'handed_off_to' => $u->id, 'last_message_at' => now()]);
        if ($c->mode === 'waiting') {
            Audit::log($u, 'live_chat_accept', 'chat_conversations', $id);
        }

        return ['ok' => true];
    }

    public function end(Request $request, int $id)
    {
        $this->conv($request, $id);
        DB::table('chat_messages')->insert(['conversation_id' => $id, 'role' => 'system', 'content' => 'The staff member ended the live chat. Samaritan AI is back to help you.', 'created_at' => now()]);
        DB::table('chat_conversations')->where('id', $id)->update(['mode' => 'ai', 'handed_off_to' => null, 'last_message_at' => now()]);
        Audit::log($request->user(), 'live_chat_end', 'chat_conversations', $id);

        return ['ok' => true];
    }
}
