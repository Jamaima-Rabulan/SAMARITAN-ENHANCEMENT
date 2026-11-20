import { t } from "../lib/i18n";
import { Plus, Trash2 } from 'lucide-react';
import { api, fmtDate } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useChatSessions } from '../lib/useChatSessions';
import ChatPanel from '../components/ChatPanel';
const MEMBER_SUGGESTIONS = ['Magkano pa ang balance ko?', 'Why do I have a penalty?', 'Paano mag-request ng hospitalization assistance?', 'Remind me to pay on my next payday'];
const STAFF_SUGGESTIONS = ['List members 3+ months overdue and draft reminders', 'Check remittances from the last 30 days', 'Summarize collections this year', 'Look up member BON-2023-0001'];
export default function AssistantPage() {
  const {
    user
  } = useAuth();
  const {
    sessions,
    active,
    setActive,
    startNew,
    refresh
  } = useChatSessions();
  const staff = ['admin', 'superadmin', 'manager'].includes(user.role);
  const member = user.role === 'customer';
  const remove = async sid => {
    await api(`/chat/sessions/${sid}`, {
      method: 'DELETE'
    });
    const list = await refresh();
    if (sid === active) list.length ? setActive(list[0].session_id) : startNew();
  };
  return <div className="max-w-6xl">
      <p className="label">{staff ? t("AI Agent Console") : 'Personalized Chatbot'}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2" data-testid="assistant-page-title">{staff ? 'Your operations agent' : 'Samaritan AI'}</h1>
      <p className="text-sm md:text-base text-ink-3 mt-3 max-w-2xl">
        {staff ? 'Ask the agent to find overdue accounts, draft reminders, check remittances, or summarize collections. Anything that changes records goes to AI Approvals first.' : member ? 'Answers come from your own plan and payment records. Requests and reminders are drafted for you and approved by our staff.' : 'Ask about plans, policies, and procedures.'}
      </p>
      <div className="mt-8 grid md:grid-cols-[240px_1fr] gap-5">
        <aside className="card p-3 h-fit" data-testid="chat-session-list">
          <button onClick={startNew} className="btn-ghost w-full mb-2" data-testid="new-chat-button"><Plus size={16} />{t("New chat")}</button>
          {sessions.map(s => <div key={s.session_id} className={`group flex items-center gap-1 rounded-xl px-3 py-2 text-sm cursor-pointer transition-colors ${s.session_id === active ? 'bg-ivory-2' : 'hover:bg-ivory'}`} onClick={() => setActive(s.session_id)} data-testid="chat-session-item">
              <div className="flex-1 min-w-0"><div className="truncate">{s.title || 'New conversation'}</div><div className="text-[11px] text-ink-3">{fmtDate(s.last_message_at || s.started_at)}</div></div>
              <button onClick={e => {
            e.stopPropagation();
            remove(s.session_id);
          }} className="opacity-0 group-hover:opacity-100 text-ink-3 hover:text-rust" aria-label={t("Delete chat")} data-testid="delete-chat-button"><Trash2 size={14} /></button>
            </div>)}
        </aside>
        <div className="card overflow-hidden h-[70vh] flex">
          <ChatPanel key={active} sessionId={active} className="flex-1" onActivity={refresh} suggestions={staff ? STAFF_SUGGESTIONS : member ? MEMBER_SUGGESTIONS : []} greeting={{
          title: `Hello, ${user.first_name || user.full_name}.`,
          body: staff ? 'What should we work on today?' : 'Ask in English or Filipino — I will answer from your records.'
        }} />
        </div>
      </div>
    </div>;
}
