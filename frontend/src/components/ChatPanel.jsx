import { LiveInput, LiveForm } from './LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useRef, useState } from 'react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { ArrowUp, Bot, ClipboardCheck, Headset, Loader2, PhoneOff, UserRound, Wrench } from 'lucide-react';
import { api, streamChat } from '../lib/api';
const TOOL_LABEL = {
  get_my_account: 'Checked your account',
  get_my_payment_history: 'Looked up payments',
  list_assistance_types: 'Checked assistance types',
  get_my_assistance_requests: 'Looked up your requests',
  draft_assistance_request: 'Drafted assistance request',
  set_payment_reminder: 'Drafted payment reminder',
  list_overdue_members: 'Listed overdue members',
  get_member_account: 'Looked up member',
  draft_overdue_reminders: 'Drafted reminders',
  check_remittances: 'Checked remittances',
  summarize_sales: 'Pulled collection totals'
};
function ToolChip({
  ev
}) {
  const proposed = ev.result?.status === 'proposed';
  const failed = !!ev.result?.error;
  return <div data-testid="chat-tool-chip" className={`inline-flex items-center gap-2 rounded-full px-3 py-1 text-[11px] font-medium ${proposed ? 'bg-brass-soft text-brass-2' : failed ? 'bg-rust-soft text-rust' : 'bg-sage-soft text-sage-2'}`}>
      {proposed ? <ClipboardCheck size={12} /> : <Wrench size={12} />}
      {TOOL_LABEL[ev.name] || ev.name}{proposed ? ' · waiting for admin approval' : ''}{failed ? ` · ${ev.result.error}` : ''}
    </div>;
}
function Bubble({
  m
}) {
  if (m.role === 'tool') return <div className="pl-11"><ToolChip ev={m.content} /></div>;
  if (m.role === 'system') return <p className="text-center text-[11px] text-ink-3 px-6" data-testid="chat-system-message">{m.content}</p>;
  if (m.role === 'staff') return <div className="flex gap-3 animate-rise">
      <div className="h-8 w-8 shrink-0 rounded-full bg-brass text-white grid place-items-center"><UserRound size={16} /></div>
      <div className="max-w-[85%]"><p className="text-[11px] text-brass-2 mb-1" data-testid="chat-staff-name">{m.sender_name} · Samaritan staff</p>
        <div className="rounded-2xl rounded-bl-sm px-4 py-3 text-sm bg-brass-soft border border-brass/30 whitespace-pre-line" data-testid="chat-staff-message">{m.content}</div></div>
    </div>;
  const mine = m.role === 'user';
  return <div className={`flex gap-3 animate-rise ${mine ? 'justify-end' : ''}`}>
      {!mine && <div className="h-8 w-8 shrink-0 rounded-full bg-sage text-white grid place-items-center"><Bot size={16} /></div>}
      <div data-testid={mine ? 'chat-user-message' : 'chat-assistant-message'} className={`max-w-[85%] rounded-2xl px-4 py-3 text-sm leading-relaxed ${mine ? 'bg-ink text-ivory rounded-br-sm' : 'bg-white border border-ivory-3 rounded-bl-sm prose-chat'}`}>
        {mine ? m.content : m.content ? <ReactMarkdown remarkPlugins={[remarkGfm]}>{m.content}</ReactMarkdown> : <span className="inline-flex gap-1" data-testid="chat-typing"><i className="h-1.5 w-1.5 rounded-full bg-ink-3 animate-blink" /><i className="h-1.5 w-1.5 rounded-full bg-ink-3 animate-blink [animation-delay:.2s]" /><i className="h-1.5 w-1.5 rounded-full bg-ink-3 animate-blink [animation-delay:.4s]" /></span>}
      </div>
    </div>;
}
export default function ChatPanel({
  sessionId,
  publicMode = false,
  suggestions = [],
  onActivity,
  greeting,
  answerLocally,
  requestTimeoutMs,
  className = ''
}) {
  const [messages, setMessages] = useState([]);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const endRef = useRef(null);
  const base = publicMode ? '/public/chat/sessions' : '/chat/sessions';
  const [mode, setMode] = useState({
    mode: 'ai'
  });
  const reload = () => api(`${base}/${sessionId}/messages`).then(setMessages).catch(() => {});
  useEffect(() => {
    if (!sessionId || publicMode) return undefined;
    let prev = 'ai';
    const tick = () => api(`${base}/${sessionId}/state`).then(s => {
      setMode(s);
      if (s.mode !== 'ai' || prev !== 'ai') reload();
      prev = s.mode;
    }).catch(() => {});
    tick();
    const t = setInterval(tick, 4000);
    return () => clearInterval(t);
  }, [sessionId, publicMode]);
  const handoff = async () => {
    try {
      setMode(await api(`${base}/${sessionId}/handoff`, {
        method: 'POST'
      }));
      reload();
    } catch (e) {
      setMessages(m => [...m, {
        role: 'system',
        content: e.message
      }]);
    }
  };
  const endLive = async () => {
    try {
      setMode(await api(`${base}/${sessionId}/end-live`, {
        method: 'POST'
      }));
      reload();
    } catch (e) {
      setMessages(m => [...m, {
        role: 'system',
        content: e.message
      }]);
    }
  };
  const human = !publicMode && mode.mode !== 'ai';
  useEffect(() => {
    if (!sessionId) return;
    api(`${base}/${sessionId}/messages`).then(setMessages).catch(() => setMessages([]));
  }, [sessionId, base]);
  useEffect(() => {
    endRef.current?.scrollIntoView({
      behavior: 'smooth',
      block: 'end'
    });
  }, [messages]);
  const send = async msg => {
    const q = (msg ?? text).trim();
    if (!q || busy || !sessionId) return;
    setText('');
    const localReply = answerLocally?.(q);
    if (localReply) {
      setMessages(current => [...current, { role: 'user', content: q }, { role: 'assistant', content: localReply }]);
      return;
    }
    setBusy(true);
    setMessages(m => [...m, {
      role: 'user',
      content: q
    }, {
      role: 'assistant',
      content: '',
      live: true
    }]);
    const patchLive = fn => setMessages(m => m.map(x => x.live ? fn(x) : x));
    try {
      const signal = requestTimeoutMs ? AbortSignal.timeout(requestTimeoutMs) : undefined;
      await streamChat(`${base}/${sessionId}/message`, q, ev => {
        if (ev.type === 'delta') patchLive(x => ({
          ...x,
          content: x.content + ev.text
        }));
        if (ev.type === 'tool_result') setMessages(m => {
          const i = m.findIndex(x => x.live);
          return [...m.slice(0, i), {
            role: 'tool',
            content: ev
          }, ...m.slice(i)];
        });
        if (ev.type === 'error') patchLive(x => ({
          ...x,
          content: x.content || ev.message
        }));
        if (ev.type === 'human') setMessages(m => m.filter(x => !x.live));
      }, signal);
    } catch (e) {
      const timedOut = e.name === 'TimeoutError' || e.name === 'AbortError';
      patchLive(x => ({
        ...x,
        content: timedOut
          ? [x.content, 'AI chat is taking too long. You can try again or compare plans by monthly budget above.'].filter(Boolean).join('\n\n')
          : e.message
      }));
    } finally {
      setMessages(m => m.map(x => x.live ? {
        role: x.role,
        content: x.content || 'No reply received.'
      } : x));
      setBusy(false);
      onActivity?.();
    }
  };
  return <div className={`flex flex-col min-h-0 ${className}`} data-testid="chat-panel">
      <div className="flex-1 overflow-y-auto space-y-4 p-4 md:p-5" data-testid="chat-messages">
        {messages.length === 0 && <div className="text-sm text-ink-3 animate-rise" data-testid="chat-greeting">
            <p className="font-display text-xl text-ink mb-1">{greeting?.title || 'Kumusta! How can I help?'}</p>
            <p>{greeting?.body || 'Ask in English or Filipino.'}</p>
          </div>}
        {messages.map((m, i) => <Bubble key={m.id || i} m={m} />)}
        <div ref={endRef} />
      </div>
      {messages.length === 0 && suggestions.length > 0 && <div className="flex flex-wrap gap-2 px-4 pb-3">
          {suggestions.map((s, i) => <button key={s} onClick={() => send(s)} data-testid={`chat-suggestion-${i}`} className="rounded-full border border-ivory-3 bg-white px-3 py-1.5 text-xs text-ink-2 hover:border-brass hover:text-ink transition-colors">{s}</button>)}
        </div>}
      {!publicMode && sessionId && <div className="flex items-center justify-between gap-2 px-4 py-2 border-t border-ivory-3 text-xs bg-white/70" data-testid="chat-mode-bar">
          <span className="text-ink-3" data-testid="chat-mode-label">{mode.mode === 'ai' ? 'Replying: Samaritan AI' : mode.mode === 'waiting' ? 'Waiting for a staff member…' : `Replying: ${mode.staff_name || 'Samaritan staff'}`}</span>
          {mode.mode === 'ai' && <button type="button" onClick={handoff} className="inline-flex items-center gap-1.5 rounded-full border border-brass/50 px-3 py-1 text-brass-2 hover:bg-brass-soft transition-colors" data-testid="chat-talk-to-person-button"><Headset size={13} />{t("Talk to a person")}</button>}
          {mode.mode !== 'ai' && <button type="button" onClick={endLive} className="inline-flex items-center gap-1.5 rounded-full border border-rust/40 px-3 py-1 text-rust hover:bg-rust-soft transition-colors" data-testid="chat-end-live-button"><PhoneOff size={13} /> {mode.mode === 'waiting' ? t("Cancel") : t("End live chat")}</button>}
        </div>}
      <LiveForm onSubmit={e => {
      e.preventDefault();
      send();
    }} className="border-t border-ivory-3 p-3 flex gap-2 bg-ivory/60">
        <LiveInput value={text} onChange={e => setText(e.target.value)} placeholder={t("Type your question\u2026 / Isulat ang tanong mo\u2026")} className="input py-2.5" maxLength={2000} data-testid="chat-input" disabled={!sessionId} aria-label={t("Type your question\u2026 / Isulat ang tanong mo\u2026")} />
        <button className="btn-ink !px-3.5 !rounded-xl" disabled={busy || !text.trim()} data-testid="chat-send-button" aria-label={t("Send")}>
          {busy ? <Loader2 size={18} className="animate-spin" /> : <ArrowUp size={18} />}
        </button>
      </LiveForm>
      <p className="px-4 pb-3 text-[10px] text-ink-3 bg-ivory/60" data-testid="chat-ai-notice">{human ? mode.mode === 'waiting' ? 'A Samaritan staff member will join shortly. Samaritan AI stays quiet during a live chat.' : `You are chatting with ${mode.staff_name || 'a Samaritan staff member'}. Samaritan AI stays quiet until the live chat ends.` : 'AI answer — please confirm important details with Samaritan staff.'}</p>
    </div>;
}
