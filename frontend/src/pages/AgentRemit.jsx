import { LiveInput, LiveSelect } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { api, fmtDate, peso } from '../lib/api';
import DataTable from '../components/DataTable';
const TONE = {
  submitted: 'bg-brass-soft text-brass-2',
  verified: 'bg-sage-soft text-sage-2',
  rejected: 'bg-rust-soft text-rust'
};
export const StatusPill = ({
  s
}) => <span className={`rounded-full px-2 py-0.5 text-[11px] ${TONE[s] || 'bg-ivory-2'}`}>{s}</span>;
export const METHODS = [['cash', 'Cash (hand-over)'], ['gcash', 'GCash'], ['paymaya', 'PayMaya'], ['bank_transfer', 'Bank transfer']];
export const remitColumns = (extra = []) => [{
  key: 'ref',
  label: t("Reference"),
  text: r => r.reference_code,
  render: r => <span className="font-mono">{r.reference_code}</span>
}, ...extra, {
  key: 'count',
  label: t("Payments"),
  text: r => r.payment_count ?? r.remittance_count
}, {
  key: 'collected',
  label: t("Collected"),
  text: r => peso(r.total_collected),
  className: 'font-mono'
}, {
  key: 'incentive',
  label: t("Incentive"),
  text: r => peso(r.total_incentive),
  className: 'font-mono'
}, {
  key: 'net',
  label: t("Net to remit"),
  text: r => peso(r.net_to_remit),
  className: 'font-mono'
}, {
  key: 'method',
  label: t("Method"),
  text: r => r.payment_method
}, {
  key: 'date',
  label: t("Date"),
  text: r => fmtDate(r.submitted_at || r.created_at),
  className: 'whitespace-nowrap'
}, {
  key: 'status',
  label: t("Status"),
  text: r => r.status,
  render: r => <StatusPill s={r.status} />
}];
export const remitDetails = (r, extra) => ({
  title: r.reference_code,
  subtitle: `${peso(r.net_to_remit)} net · ${r.status}`,
  fields: [['Status', r.status], ['Agent / manager', r.agent_name || r.manager_name], ['Branch', r.branch_name], ['Payments', r.payment_count ?? r.remittance_count], ['Collected', peso(r.total_collected)], ['Incentive', peso(r.total_incentive)], ['Net to remit', peso(r.net_to_remit)], ['Method', r.payment_method], ['Submitted', fmtDate(r.submitted_at || r.created_at)], ['Decided by', r.verifier_name], ['Decided on', fmtDate(r.verified_at)], ['Rejection reason', r.rejection_reason], ['Notes', r.notes]],
  extra
});
export default function AgentRemit() {
  const [d, setD] = useState(null);
  const [sel, setSel] = useState([]);
  const [method, setMethod] = useState('cash');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const load = useCallback(() => api('/agent/remit').then(x => {
    setD(x);
    setSel(x.payments.map(p => p.id));
  }), []);
  useEffect(() => {
    load();
  }, [load]);
  if (!d) return <p className="text-ink-3">{t("Loading\u2026")}</p>;
  const chosen = d.payments.filter(p => sel.includes(p.id));
  const total = chosen.reduce((s, p) => s + Number(p.amount), 0);
  const inc = chosen.reduce((s, p) => s + Number(p.incentive_amount), 0);
  const submit = async () => {
    setBusy(true);
    try {
      const r = await api('/agent/remittances', {
        method: 'POST',
        body: {
          payment_ids: sel,
          payment_method: method,
          notes
        }
      });
      toast.success(`Remittance ${r.reference_code} submitted to your branch manager.`);
      setNotes('');
      load();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const all = sel.length === d.payments.length && d.payments.length > 0;
  const columns = [{
    key: 'sel',
    print: false,
    head: <LiveInput type="checkbox" checked={all} onChange={e => setSel(e.target.checked ? d.payments.map(p => p.id) : [])} data-testid="remit-select-all" aria-label={t("Select all")} />,
    render: p => <LiveInput type="checkbox" checked={sel.includes(p.id)} onChange={e => setSel(e.target.checked ? [...sel, p.id] : sel.filter(x => x !== p.id))} data-testid={`remit-select-${p.id}`} aria-label={t("Select")} />
  }, {
    key: 'date',
    label: t("Date"),
    text: p => fmtDate(p.payment_date)
  }, {
    key: 'client',
    label: t("Client"),
    text: p => `${p.member_name} (${p.receipt_number})`,
    render: p => <>{p.member_name}<div className="font-mono text-[11px] text-ink-3">{p.receipt_number}</div></>
  }, {
    key: 'amount',
    label: t("Amount"),
    text: p => peso(p.amount),
    className: 'font-mono'
  }, {
    key: 'incentive',
    label: t("Incentive"),
    text: p => peso(p.incentive_amount),
    className: 'font-mono text-sage-2'
  }];
  return <div className="max-w-6xl" data-testid="agent-remit-page">
      <p className="label">{t("Agent \u2192 Branch manager")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Remit collections")}</h1>
      <p className="text-sm text-ink-3 mt-3 max-w-2xl">{t("Only the cash you collected yourself is listed. GCash, PayMaya and bank payments go straight to Samaritan, and old ledger entries are not remitted.")}</p>
      <div className="grid lg:grid-cols-[1fr_340px] gap-6 mt-8">
        <DataTable testid="remit-payments" title={t("Cash not yet remitted")} columns={columns} rows={d.payments} empty={t("All collections are remitted.")} details={p => ({
        title: peso(p.amount),
        subtitle: p.member_name,
        fields: [['Receipt no.', p.receipt_number], ['Client', p.member_name], ['Membership no.', p.membership_number], ['Plan', p.plan_name], ['Method', p.method_name], ['Date', fmtDate(p.payment_date)], ['Your incentive', peso(p.incentive_amount)]]
      })} />
        <div className="card p-5 h-fit space-y-3" data-testid="remit-summary">
          {[[t("Collected"), total], ['Your incentive', inc], [t("Net to remit"), total - inc]].map(([k, v]) => <div key={k} className="flex justify-between text-sm"><span className="text-ink-3">{k}</span><span className="font-mono" data-testid={`remit-${k.toLowerCase().replace(/\s/g, '-')}`}>{peso(v)}</span></div>)}
          <LiveSelect className="input" value={method} onChange={e => setMethod(e.target.value)} data-testid="remit-method-select" aria-label="remit method select">{METHODS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</LiveSelect>
          <LiveInput className="input" placeholder={t("Notes (optional)")} value={notes} onChange={e => setNotes(e.target.value)} data-testid="remit-notes-input" aria-label={t("Notes (optional)")} />
          <button className="btn-ink w-full" disabled={busy || !sel.length} onClick={submit} data-testid="remit-submit-button">{busy ? 'Submitting…' : `Remit ${chosen.length} payment(s)`}</button>
        </div>
      </div>
      <h2 className="font-display text-2xl mt-10 mb-3">{t("History")}</h2>
      <DataTable testid="remit-history" title={t("My remittance history")} columns={remitColumns()} rows={d.history} details={r => remitDetails(r)} empty={t("No remittances yet.")} />
    </div>;
}
