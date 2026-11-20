import { LiveInput, LiveSelect } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Check, X } from 'lucide-react';
import { api, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import { METHODS, remitColumns, remitDetails } from './AgentRemit';
import DataTable from '../components/DataTable';
import { useReasonDialog } from '../components/ReasonDialog';
function Items({
  id
}) {
  const [rows, setRows] = useState(null);
  useEffect(() => {
    api(`/remittances/agent/${id}/items`).then(setRows).catch(() => setRows([]));
  }, [id]);
  return <div data-testid="remittance-items"><p className="label mb-2">{t("Payments in this remittance")}</p>
      <div className="rounded-xl bg-ivory p-3 space-y-1">{rows === null ? <p className="text-xs text-ink-3">{t("Loading\u2026")}</p> : rows.map(p => <div key={p.id} className="flex justify-between text-xs"><span>{p.member_name} · {p.receipt_number} · {fmtDate(p.payment_date)}</span><span className="font-mono">{peso(p.amount)}</span></div>)}</div></div>;
}
const Decide = ({
  id,
  prefix,
  onDecide
}) => <span className="flex gap-1 justify-end">
    <button className="btn-sage !px-2.5 !py-1.5" onClick={() => onDecide('verify')} data-testid={`${prefix}-verify-${id}`} aria-label={t("Verify")}><Check size={14} /></button>
    <button className="btn-rust !px-2.5 !py-1.5" onClick={() => onDecide('reject')} data-testid={`${prefix}-reject-${id}`} aria-label={t("Reject")}><X size={14} /></button>
  </span>;
export default function Remittances() {
  const {
    user
  } = useAuth();
  const manager = user.role === 'manager';
  const [agentRems, setAgentRems] = useState([]);
  const [branchRems, setBranchRems] = useState([]);
  const [sel, setSel] = useState([]);
  const [method, setMethod] = useState('cash');
  const [ask, dialog] = useReasonDialog();
  const load = useCallback(() => {
    api('/remittances/agent').then(setAgentRems).catch(e => toast.error(e.message));
    api('/remittances/manager').then(setBranchRems).catch(() => {});
  }, []);
  useEffect(() => {
    load();
  }, [load]);
  const decide = async (url, kind, ref) => {
    const reason = kind === 'reject' ? await ask(`Reject remittance ${ref}?`) : null;
    if (kind === 'reject' && reason === null) return;
    try {
      await api(`${url}/${kind}`, {
        method: 'POST',
        body: {
          reason
        }
      });
      toast.success(kind === 'verify' ? 'Verified.' : 'Rejected and sent back.');
      load();
    } catch (e) {
      toast.error(e.message);
    }
  };
  const forward = async () => {
    try {
      const r = await api('/remittances/manager', {
        method: 'POST',
        body: {
          remittance_ids: sel,
          payment_method: method
        }
      });
      toast.success(`Branch remittance ${r.reference_code} sent to admin.`);
      setSel([]);
      load();
    } catch (e) {
      toast.error(e.message);
    }
  };
  const forwardable = agentRems.filter(r => r.status === 'verified' && !r.manager_remittance_id);
  const agentCols = [...(manager ? [{
    key: 'sel',
    print: false,
    render: r => r.status === 'verified' && !r.manager_remittance_id ? <LiveInput type="checkbox" checked={sel.includes(r.id)} onChange={e => setSel(e.target.checked ? [...sel, r.id] : sel.filter(x => x !== r.id))} data-testid={`agent-remittance-select-${r.id}`} aria-label={t("Select")} /> : null
  }] : []), ...remitColumns([{
    key: 'agent',
    label: t("Agent"),
    text: r => r.agent_name
  }]), {
    key: 'fwd',
    label: t("Forwarded"),
    text: r => r.manager_remittance_id ? 'Yes' : 'No'
  }, ...(manager ? [{
    key: 'act',
    print: false,
    render: r => r.status === 'submitted' && <Decide id={r.id} prefix="agent-remittance" onDecide={k => decide(`/remittances/agent/${r.id}`, k, r.reference_code)} />
  }] : [])];
  const branchCols = [...remitColumns([{
    key: 'mgr',
    label: t("Manager"),
    text: r => r.manager_name
  }, {
    key: 'branch',
    label: t("Branch"),
    text: r => r.branch_name
  }]), ...(!manager ? [{
    key: 'act',
    print: false,
    render: r => r.status === 'submitted' && <Decide id={r.id} prefix="branch-remittance" onDecide={k => decide(`/remittances/manager/${r.id}`, k, r.reference_code)} />
  }] : [])];
  const branchTable = <DataTable testid="branch-remittances" title={t("Branch remittances")} columns={branchCols} rows={branchRems} details={r => remitDetails(r)} empty={t("No branch remittances yet.")} />;
  return <div className="max-w-6xl" data-testid="remittances-page">
      <p className="label">{manager ? 'Agent → Manager → Admin' : t("Branch remittances")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Remittances")}</h1>
      {!manager && <><h2 className="font-display text-2xl mt-8 mb-3">{t("Branch remittances from managers")}</h2>{branchTable}</>}
      <h2 className="font-display text-2xl mt-8 mb-3">{t("Agent remittances")}</h2>
      <DataTable testid="agent-remittances" title={t("Agent remittances")} columns={agentCols} rows={agentRems} details={r => remitDetails(r, <Items id={r.id} />)} empty={t("No agent remittances yet.")} />
      {manager && <div className="card p-5 mt-4 flex flex-wrap items-center gap-3" data-testid="forward-to-admin-card">
          <p className="text-sm flex-1">{t("Forward")}<b>{sel.length}</b> verified remittance(s) · <span className="font-mono">{peso(forwardable.filter(r => sel.includes(r.id)).reduce((s, r) => s + Number(r.net_to_remit), 0))}</span>{t("to admin")}</p>
          <LiveSelect className="input !w-auto" value={method} onChange={e => setMethod(e.target.value)} data-testid="forward-method-select" aria-label="forward method select">{METHODS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</LiveSelect>
          <button className="btn-ink" disabled={!sel.length} onClick={forward} data-testid="forward-to-admin-button">{t("Remit to admin")}</button>
        </div>}
      {manager && <><h2 className="font-display text-2xl mt-8 mb-3">{t("My branch remittances")}</h2>{branchTable}</>}
      {dialog}
    </div>;
}
