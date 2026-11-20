import { LiveInput, LiveTextarea } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Check, Pencil, X } from 'lucide-react';
import { Printer } from 'lucide-react';
import { api, fmtDate, peso } from '../lib/api';
import Pager, { usePaged } from '../components/Pager';
import { printRecords } from '../lib/print';
const TABS = [['proposed', 'Waiting'], ['executed', 'Approved'], ['rejected', 'Rejected'], ['', 'All']];
const TOOL = {
  draft_assistance_request: 'Assistance request',
  set_payment_reminder: 'Payment reminder',
  draft_overdue_reminders: 'Overdue reminders'
};
const TONE = {
  proposed: 'bg-brass-soft text-brass-2',
  executed: 'bg-sage-soft text-sage-2',
  rejected: 'bg-rust-soft text-rust',
  failed: 'bg-rust-soft text-rust'
};
function Details({
  a,
  edit,
  setEdit,
  editing
}) {
  const inp = a.input_json;
  if (a.tool_name === 'draft_overdue_reminders') {
    return <div className="space-y-2 mt-4">
        {inp.reminders.map(r => {
        const removed = (edit.remove_member_ids || []).includes(r.member_id);
        const msg = edit.reminders?.find(x => x.member_id === r.member_id)?.message ?? r.message;
        return <div key={r.member_id} className={`rounded-xl border border-ivory-3 p-3 text-sm ${removed ? 'opacity-40 line-through' : ''}`} data-testid="approval-reminder-row">
              <div className="flex justify-between gap-2"><span className="font-medium">{r.full_name} <span className="text-ink-3 font-mono text-xs">{r.membership_number}</span></span>
                {editing && <button className="text-xs text-rust" data-testid="approval-remove-recipient" onClick={() => setEdit(e => ({
              ...e,
              remove_member_ids: removed ? e.remove_member_ids.filter(x => x !== r.member_id) : [...(e.remove_member_ids || []), r.member_id]
            }))}>{removed ? 'Keep' : 'Remove'}</button>}</div>
              {editing && !removed ? <LiveTextarea className="input mt-2 text-sm" rows={3} value={msg} maxLength={400} data-testid="approval-reminder-message-input" onChange={ev => setEdit(e => ({
            ...e,
            reminders: [...(e.reminders || []).filter(x => x.member_id !== r.member_id), {
              member_id: r.member_id,
              message: ev.target.value
            }]
          }))} aria-label="approval reminder message input" /> : <p className="text-ink-2 mt-1">{msg}</p>}
            </div>;
      })}
      </div>;
  }
  const fields = a.tool_name === 'draft_assistance_request' ? [['Type', inp.type_code], ['Amount', editing ? null : peso(edit.amount ?? inp.amount), 'amount', 'number'], ['Reason', editing ? null : edit.reason ?? inp.reason, 'reason', 'text']] : [['Remind on', editing ? null : fmtDate(edit.remind_on ?? inp.remind_on), 'remind_on', 'date'], ['Note', editing ? null : (edit.note ?? inp.note) || '—', 'note', 'text']];
  return <dl className="grid sm:grid-cols-3 gap-3 mt-4 text-sm">
      {fields.map(([k, v, key, type]) => <div key={k} className={key === 'reason' || key === 'note' ? 'sm:col-span-2' : ''}>
          <dt className="label">{k}</dt>
          {v === null ? <LiveInput className="input mt-1 !py-2" type={type} defaultValue={inp[key]} data-testid={`approval-edit-${key}`} onChange={e => setEdit(x => ({
        ...x,
        [key]: type === 'number' ? Number(e.target.value) : e.target.value
      }))} /> : <dd className="mt-1">{v}</dd>}
        </div>)}
    </dl>;
}
function ActionCard({
  a,
  onDone
}) {
  const [editing, setEditing] = useState(false);
  const [edit, setEdit] = useState({});
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const decide = async kind => {
    setBusy(true);
    try {
      const r = await api(`/agent/actions/${a.id}/${kind}`, {
        method: 'POST',
        body: kind === 'approve' ? {
          input: Object.keys(edit).length ? edit : null,
          note
        } : {
          note
        }
      });
      r.status === 'failed' ? toast.error(`Could not run: ${r.result?.error}`) : toast.success(kind === 'approve' ? 'Approved and done.' : 'Draft rejected.');
      onDone();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  return <article className="card p-5 md:p-6 animate-rise" data-testid={`approval-card-${a.id}`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div className="flex items-center gap-2"><span className="label !text-brass-2">{TOOL[a.tool_name] || a.tool_name}</span>
            <span className={`rounded-full px-2 py-0.5 text-[11px] ${TONE[a.status]}`} data-testid="approval-status">{a.status}</span></div>
          <h3 className="font-display text-xl mt-1">{a.summary}</h3>
          <p className="text-xs text-ink-3 mt-1">{t("Asked by")}{a.requested_by_name} ({a.requested_role}) · {fmtDate(a.created_at)} · “{a.goal}”</p>
        </div>
      </div>
      <Details a={a} edit={edit} setEdit={setEdit} editing={editing} />
      {a.status === 'proposed' ? <div className="mt-5 flex flex-wrap items-center gap-2">
          <LiveInput className="input !py-2 flex-1 min-w-[200px]" placeholder={t("Note to requester (optional)")} value={note} onChange={e => setNote(e.target.value)} data-testid="approval-note-input" aria-label={t("Note to requester (optional)")} />
          <button className="btn-ghost" onClick={() => setEditing(v => !v)} data-testid="approval-edit-button"><Pencil size={15} /> {editing ? 'Done editing' : t("Edit")}</button>
          <button className="btn-rust" disabled={busy} onClick={() => decide('reject')} data-testid="approval-reject-button"><X size={15} />{t("Reject")}</button>
          <button className="btn-sage" disabled={busy} onClick={() => decide('approve')} data-testid="approval-approve-button"><Check size={15} />{t("Approve")}</button>
        </div> : <p className="mt-4 text-xs text-ink-3" data-testid="approval-decision">{t("Decided by")}{a.decided_by_name}{t("on")}{fmtDate(a.decided_at)}{a.decision_note ? ` — ${a.decision_note}` : ''}
          {a.result_json && !a.result_json.error ? ` · Result: ${Object.entries(a.result_json).map(([k, v]) => `${k.replace(/_/g, ' ')} ${v}`).join(', ')}` : ''}
          {a.result_json?.error ? ` · Error: ${a.result_json.error}` : ''}</p>}
    </article>;
}
export default function Approvals() {
  const [tab, setTab] = useState('proposed');
  const [rows, setRows] = useState(null);
  const [counts, setCounts] = useState({});
  const [page, setPage] = useState(1);
  const [size, setSize] = useState(10);
  const paged = usePaged(rows || [], page, size);
  const load = useCallback(() => {
    api(`/agent/actions${tab ? `?status=${tab}` : ''}`).then(setRows).catch(e => toast.error(e.message));
    api('/agent/actions/counts').then(setCounts).catch(() => {});
  }, [tab]);
  useEffect(load, [load]);
  useEffect(() => setPage(1), [tab]);
  const print = () => printRecords('AI approvals', [{
    label: t("Type"),
    text: a => TOOL[a.tool_name] || a.tool_name
  }, {
    label: t("Summary"),
    text: a => a.summary
  }, {
    label: t("Asked by"),
    text: a => `${a.requested_by_name} (${a.requested_role})`
  }, {
    label: t("Date"),
    text: a => fmtDate(a.created_at)
  }, {
    label: t("Status"),
    text: a => a.status
  }, {
    label: t("Decided by"),
    text: a => a.decided_by_name || ''
  }, {
    label: t("Note"),
    text: a => a.decision_note || ''
  }], rows || [], `Filter: ${TABS.find(([k]) => k === tab)[1]}`);
  return <div className="max-w-5xl">
      <p className="label">{t("Human in the loop")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2" data-testid="approvals-page-title">{t("AI Approvals")}</h1>
      <p className="text-sm md:text-base text-ink-3 mt-3 max-w-2xl">{t("Every draft from the AI agent \u2014 from members and staff \u2014 waits here. Nothing changes in the records until you approve it.")}</p>
      <div className="flex flex-wrap gap-2 mt-8 mb-6 items-center" data-testid="approvals-tabs">
        {TABS.map(([k, l]) => <button key={l} onClick={() => setTab(k)} data-testid={`approvals-tab-${l.toLowerCase()}`} className={`rounded-full px-4 py-2 text-sm transition-colors ${tab === k ? 'bg-ink text-ivory' : 'bg-white border border-ivory-3 hover:bg-ivory-2'}`}>
            {l}{k && counts[k] ? <span className="ml-2 font-mono text-xs opacity-70">{counts[k]}</span> : null}
          </button>)}
        <button className="btn-ghost !py-1.5 !px-3.5 text-xs ml-auto" onClick={print} disabled={!rows?.length} data-testid="approvals-print-all"><Printer size={14} />{t("Print all (")}{rows?.length || 0})</button>
      </div>
      <div className="space-y-4">
        {rows === null ? <p className="text-ink-3">{t("Loading\u2026")}</p> : rows.length === 0 ? <div className="card p-10 text-center text-ink-3" data-testid="approvals-empty">{t("No drafts here. Ask the AI agent to prepare something.")}</div> : paged.slice.map(a => <ActionCard key={a.id} a={a} onDone={load} />)}
      </div>
      {!!rows?.length && <div className="card mt-4"><Pager page={paged.page} pages={paged.pages} size={size} total={rows.length} setPage={setPage} setSize={setSize} testid="approvals-pager" /></div>}
    </div>;
}
