import { LiveInput, LiveForm } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useRef, useState } from 'react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import Pager, { usePaged } from '../components/Pager';
import { toast } from 'sonner';
import { Bot, Send, UserRound } from 'lucide-react';
import { api, fmtDate } from '../lib/api';
import { FieldError } from '../components/EnrollFields';
export default function LiveChat() {
  const [list, setList] = useState([]);
  const [active, setActive] = useState(null);
  const [thread, setThread] = useState(null);
  const [text, setText] = useState('');
  const [err, setErr] = useState('');
  const endRef = useRef(null);
  const [page, setPage] = useState(1);
  const [size, setSize] = useState(10);
  const paged = usePaged(list, page, size);
  const loadList = useCallback(() => api('/livechat').then(setList).catch(() => {}), []);
  const loadThread = useCallback(() => {
    if (active) api(`/livechat/${active}`).then(setThread).catch(() => {
      setActive(null);
      setThread(null);
    });
  }, [active]);
  useEffect(() => {
    loadList();
    const t = setInterval(loadList, 5000);
    return () => clearInterval(t);
  }, [loadList]);
  useEffect(() => {
    loadThread();
    const t = setInterval(loadThread, 4000);
    return () => clearInterval(t);
  }, [loadThread]);
  useEffect(() => {
    endRef.current?.scrollIntoView({
      block: 'end'
    });
  }, [thread?.messages?.length]);
  const reply = async e => {
    e.preventDefault();
    if (!text.trim()) return setErr('Type a reply first.');
    try {
      await api(`/livechat/${active}/reply`, {
        method: 'POST',
        body: {
          text
        }
      });
      setText('');
      setErr('');
      loadThread();
      loadList();
    } catch (x) {
      toast.error(x.message);
    }
  };
  const end = async () => {
    await api(`/livechat/${active}/end`, {
      method: 'POST'
    });
    toast.success('Live chat ended. Samaritan AI is back on.');
    setActive(null);
    setThread(null);
    loadList();
  };
  return <div className="max-w-6xl" data-testid="livechat-page">
      <p className="label">{t("Human agent")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Live Chat inbox")}</h1>
      <div className="grid md:grid-cols-[280px_1fr] gap-5 mt-8">
        <aside className="card p-2 h-fit" data-testid="livechat-list">
          {paged.slice.map(c => <button key={c.id} onClick={() => setActive(c.id)} data-testid={`livechat-item-${c.id}`} className={`w-full text-left rounded-xl px-3 py-2.5 transition-colors ${active === c.id ? 'bg-ivory-2' : 'hover:bg-ivory'}`}>
              <div className="flex justify-between gap-2 text-sm"><span className="font-medium truncate">{c.member_name}</span>
                <span className={`rounded-full px-2 py-0.5 text-[10px] ${c.mode === 'waiting' ? 'bg-rust-soft text-rust' : 'bg-sage-soft text-sage-2'}`}>{c.mode === 'waiting' ? 'waiting' : c.staff_name}</span></div>
              <div className="text-[11px] text-ink-3 truncate">{c.branch_name} · {fmtDate(c.last_message_at)}</div>
            </button>)}
          {list.length > size && <Pager page={paged.page} pages={paged.pages} size={size} total={list.length} setPage={setPage} setSize={setSize} testid="livechat-pager" />}
          {!list.length && <p className="p-4 text-sm text-ink-3" data-testid="livechat-empty">{t("No one is waiting. Chats appear here when a member taps \u201CTalk to a person\u201D.")}</p>}
        </aside>
        <div className="card flex flex-col h-[70vh] overflow-hidden">
          {!thread ? <p className="m-auto text-ink-3 text-sm">{t("Select a chat to see the full conversation.")}</p> : <>
            <div className="flex justify-between items-center px-5 py-3 border-b border-ivory-3">
              <div><p className="font-display text-lg">{thread.conversation.member_name}</p><p className="text-[11px] text-ink-3">{t("The AI stays quiet while you are handling this chat.")}</p></div>
              <button className="btn-ghost !py-1.5" onClick={end} data-testid="livechat-end-button">{t("End live chat")}</button>
            </div>
            <div className="flex-1 overflow-y-auto p-5 space-y-3" data-testid="livechat-thread">
              {thread.messages.map(m => m.role === 'system' ? <p key={m.id} className="text-center text-[11px] text-ink-3">{m.content}</p> : <div key={m.id} className={`flex gap-2 ${m.role === 'user' ? '' : 'justify-end'}`}>
                  <div className={`max-w-[80%] rounded-2xl px-4 py-2.5 text-sm ${m.role === 'user' ? 'bg-white border border-ivory-3 whitespace-pre-line' : m.role === 'staff' ? 'bg-brass-soft whitespace-pre-line' : 'bg-sage-soft prose-chat'}`} data-testid={`livechat-msg-${m.role}`}>
                    <p className="text-[10px] text-ink-3 mb-1 flex items-center gap-1">{m.role === 'user' ? <UserRound size={11} /> : m.role === 'assistant' ? <Bot size={11} /> : null}{m.role === 'user' ? thread.conversation.member_name : m.role === 'assistant' ? 'Samaritan AI' : m.sender_name}</p>
                    {m.role === 'assistant' ? <ReactMarkdown remarkPlugins={[remarkGfm]}>{m.content}</ReactMarkdown> : m.content}
                  </div>
                </div>)}
              <div ref={endRef} />
            </div>
            <LiveForm onSubmit={reply} className="border-t border-ivory-3 p-3">
              <div className="flex gap-2">
                <LiveInput className={`input ${err ? '!border-rust' : ''}`} value={text} onChange={e => {
                setText(e.target.value);
                setErr('');
              }} placeholder={t("Type your reply to the member\u2026")} maxLength={2000} data-testid="livechat-reply-input" aria-label={t("Type your reply to the member\u2026")} />
                <button className="btn-ink !rounded-xl" data-testid="livechat-send-button" aria-label={t("Send")}><Send size={16} /></button>
              </div>
              <FieldError msg={err} testid="livechat-reply-error" />
            </LiveForm>
          </>}
        </div>
      </div>
    </div>;
}
