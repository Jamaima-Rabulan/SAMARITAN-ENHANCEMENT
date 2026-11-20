import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { Check, Eye, Printer, X } from 'lucide-react';
import { api, apiBlobUrl, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import RecordCash from '../components/RecordCash';
import DataTable from '../components/DataTable';
import Modal from '../components/Modal';
import { useReasonDialog } from '../components/ReasonDialog';
const TONE = {
  paid: 'bg-sage-soft text-sage-2',
  awaiting_verification: 'bg-brass-soft text-brass-2',
  failed: 'bg-rust-soft text-rust'
};
const TABS = [['awaiting_verification', 'Waiting'], ['paid', 'Paid'], ['failed', 'Rejected'], ['', 'All']];
const label = s => s === 'failed' ? 'rejected' : s.replace('_', ' ');
function Receipt({
  p,
  onClose
}) {
  return <Modal onClose={onClose} testid="receipt-modal">
      <p className="label">{t("Official receipt")}</p>
      <p className="font-display text-2xl">Samaritan Funeral Services</p>
      <dl className="mt-6 space-y-2 text-sm">
        {[[t("Receipt no."), p.receipt_number], [t("Member"), `${p.member_name} (${p.membership_number})`], [t("Plan"), p.plan_name], [t("Method"), p.method_name], [t("Reference"), p.reference_number || '—'], [t("Date"), fmtDate(p.payment_date || p.created_at)], [t("Status"), label(p.status)]].map(([k, v]) => <div key={k} className="flex justify-between gap-4 border-b border-ivory-2 pb-2"><dt className="text-ink-3">{k}</dt><dd className="text-right">{v}</dd></div>)}
      </dl>
      <p className="font-mono text-3xl mt-6" data-testid="receipt-amount">{peso(p.amount)}</p>
      <div className="flex gap-2 mt-6 print:hidden"><button className="btn-ink" onClick={() => window.print()} data-testid="receipt-print-button"><Printer size={15} />{t("Print")}</button><button className="btn-ghost" onClick={onClose} data-testid="receipt-close-button">{t("Close")}</button></div>
    </Modal>;
}
export default function Payments() {
  const {
    user
  } = useAuth();
  const member = user.role === 'customer';
  const approver = ['admin', 'superadmin'].includes(user.role);
  const [tab, setTab] = useState(approver ? 'awaiting_verification' : '');
  const [rows, setRows] = useState([]);
  const [proof, setProof] = useState(null);
  const [receipt, setReceipt] = useState(null);
  const [pendingDecision, setPendingDecision] = useState(null);
  const [decisionBusy, setDecisionBusy] = useState(false);
  const [ask, dialog] = useReasonDialog();
  const load = useCallback(() => {
    api(`/payments${tab ? `?status=${tab}` : ''}`).then(setRows).catch(e => toast.error(e.message));
  }, [tab]);
  useEffect(load, [load]);
  const decide = async (p, kind) => {
  if (decisionBusy || pendingDecision) return;

  if (kind === 'reject') {
    const reason = await ask(
      `Reject ${peso(p.amount)} from ${p.member_name}?`,
      'e.g. Reference number does not match the GCash/PayMaya receipt'
    );

    if (reason === null) return;

    if (!reason.trim()) {
      toast.error('Please provide a rejection reason.');
      return;
    }

    setPendingDecision({
      payment: p,
      kind,
      reason: reason.trim()
    });
    return;
  }

  setPendingDecision({
    payment: p,
    kind,
    reason: null
  });
};

const confirmDecision = async () => {
  if (!pendingDecision || decisionBusy) return;

  const { payment, kind, reason } = pendingDecision;

  setDecisionBusy(true);

  try {
    await api(`/payments/${payment.id}/${kind}`, {
      method: 'POST',
      body: { reason }
    });

    toast.success(
      kind === 'verify'
        ? 'Payment verified and applied to the schedule.'
        : 'Payment rejected.'
    );

    setPendingDecision(null);
    load();
  } catch (err) {
    toast.error(err.message);
  } finally {
    setDecisionBusy(false);
  }
};
  const view = async p => {
    try {
      setProof({
        url: await apiBlobUrl(`/payments/${p.id}/proof`),
        p
      });
    } catch (e) {
      toast.error(e.message);
    }
  };
  const columns = [{
    key: 'date',
    label: t("Date"),
    text: p => fmtDate(p.payment_date || p.created_at),
    className: 'whitespace-nowrap'
  }, ...(member ? [] : [{
    key: 'member',
    label: t("Member"),
    text: p => `${p.member_name} (${p.membership_number})`,
    render: p => <>{p.member_name}<div className="font-mono text-[11px] text-ink-3">{p.membership_number}</div></>
  }]), {
    key: 'method',
    label: t("Method"),
    text: p => `${p.method_name}${p.is_ledger_import ? ' (ledger import)' : ''}`,
    render: p => <>{p.method_name}{!!p.is_ledger_import && <span className="ml-1 text-[10px] text-ink-3">{t("\xB7 ledger")}</span>}<div className="text-[11px] text-ink-3">{p.reference_number || p.receipt_number}</div></>
  }, {
    key: 'receipt',
    label: t("Receipt no."),
    text: p => p.receipt_number,
    render: p => <span className="font-mono text-xs">{p.receipt_number}</span>
  }, {
    key: 'amount',
    label: t("Amount"),
    text: p => peso(p.amount),
    className: 'font-mono'
  }, {
    key: 'status',
    label: t("Status"),
    text: p => label(p.status),
    render: p => <span className={`rounded-full px-2 py-0.5 text-[11px] whitespace-nowrap ${TONE[p.status] || 'bg-ivory-2'}`}>{label(p.status)}</span>
  }, {
    key: 'actions',
    label: '',
    print: false,
    className: 'whitespace-nowrap text-right',
    render: p => <span className="space-x-1">
        {!!p.has_proof && <button className="btn-ghost !px-2.5 !py-1.5" onClick={() => view(p)} data-testid={`payment-proof-${p.id}`} aria-label={t("View proof")}><Eye size={14} /></button>}
        {p.status === 'paid' && <button className="btn-ghost !px-2.5 !py-1.5" onClick={() => setReceipt(p)} data-testid={`payment-receipt-${p.id}`} aria-label={t("Receipt")}><Printer size={14} /></button>}
        {approver && p.status === 'awaiting_verification' && <>
          <button className="btn-sage !px-2.5 !py-1.5" onClick={() => decide(p, 'verify')} data-testid={`payment-verify-${p.id}`} aria-label={t("Verify")}><Check size={14} /></button>
          <button className="btn-rust !px-2.5 !py-1.5" onClick={() => decide(p, 'reject')} data-testid={`payment-reject-${p.id}`} aria-label={t("Reject")}><X size={14} /></button></>}
      </span>
  }];
  const details = p => ({
    title: peso(p.amount),
    subtitle: `${p.member_name} · ${p.membership_number}`,
    fields: [['Receipt no.', p.receipt_number], ['Status', label(p.status)], ['Method', p.method_name], ['Reference', p.reference_number], ['Plan', p.plan_name], ['Payment date', fmtDate(p.payment_date)], ['Submitted', fmtDate(p.created_at)], ['Verified', fmtDate(p.verified_at)], ['Recorded by', p.recorded_by], ['Agent incentive', peso(p.incentive_amount)], ['Remitted', p.remittance_id ? `Yes (#${p.remittance_id})` : 'No'], ['Ledger import', p.is_ledger_import ? 'Yes' : 'No'], ['Notes', p.notes]],
    extra: <div className="flex gap-2">{!!p.has_proof && <button className="btn-ghost" onClick={() => view(p)} data-testid="payment-details-proof"><Eye size={14} />{t("View proof")}</button>}
      {p.status === 'paid' && <button className="btn-ghost" onClick={() => setReceipt(p)} data-testid="payment-details-receipt"><Printer size={14} />{t("Receipt")}</button>}</div>
  });
  return <div className="max-w-6xl" data-testid="payments-page">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div><p className="label">{member ? 'My receipts' : approver ? 'Verification queue' : t("Collections")}</p>
          <h1 className="font-display text-4xl sm:text-5xl mt-2">{member ? 'Payment history' : t("Payments")}</h1></div>
        {member && <Link to="/member/pay" className="btn-ink" data-testid="payments-pay-now-link">{t("Pay an installment")}</Link>}
      </div>
      <div className={`grid gap-6 mt-8 ${member ? '' : 'lg:grid-cols-[1fr_340px]'}`}>
        <div className="min-w-0">
          <DataTable testid="payments" title={member ? 'My payment history' : 'Payments'} subtitle={`Filter: ${TABS.find(([k]) => k === tab)[1]}`} columns={columns} rows={rows} details={details} empty={t("No payments here.")} toolbar={TABS.map(([k, l]) => <button key={l} onClick={() => setTab(k)} data-testid={`payments-tab-${l.toLowerCase()}`} className={`rounded-full px-4 py-1.5 text-sm transition-colors ${tab === k ? 'bg-ink text-ivory' : 'bg-white border border-ivory-3 hover:bg-ivory-2'}`}>{l}</button>)} />
        </div>
        {!member && <div><RecordCash onDone={load} /></div>}
      </div>
      {proof && <Modal onClose={() => setProof(null)} testid="proof-modal" wide>
          <p className="font-medium mb-3 pr-10">{proof.p.member_name} · {peso(proof.p.amount)} · ref {proof.p.reference_number}</p>
          <object data={proof.url} className="w-full h-[60vh] rounded-xl bg-ivory" aria-label={t("Proof of payment")}><img src={proof.url} alt="Proof of payment" className="max-h-[60vh] mx-auto" /></object>
        </Modal>}
      {receipt && <Receipt p={receipt} onClose={() => setReceipt(null)} />}
      {pendingDecision && (
  <Modal
    title={
      pendingDecision.kind === 'verify'
        ? 'Confirm payment verification'
        : 'Confirm payment rejection'
    }
    testid="payment-decision-confirmation"
    onClose={() => {
      if (!decisionBusy) setPendingDecision(null);
    }}
  >
    <p className="text-sm text-ink-3 mb-5">
      {pendingDecision.kind === 'verify'
        ? 'Please review this payment before verifying and applying it to the member schedule.'
        : 'Please review this payment and rejection reason before proceeding.'}
    </p>

    <dl className="space-y-3 text-sm">
      {[
        ['Member', pendingDecision.payment.member_name],
        ['Membership no.', pendingDecision.payment.membership_number],
        ['Receipt no.', pendingDecision.payment.receipt_number],
        ['Payment method', pendingDecision.payment.method_name],
        ['Reference', pendingDecision.payment.reference_number || 'Not provided']
      ].map(([key, value]) => (
        <div key={key} className="flex justify-between gap-4">
          <dt className="text-ink-3">{key}</dt>
          <dd className="text-right font-medium break-all">{value}</dd>
        </div>
      ))}

      {pendingDecision.kind === 'reject' && (
        <div className="border-t border-ivory-2 pt-3">
          <dt className="text-ink-3 mb-1">Rejection reason</dt>
          <dd className="font-medium whitespace-pre-wrap break-words">
            {pendingDecision.reason}
          </dd>
        </div>
      )}

      <div className="flex justify-between items-center border-t border-ivory-2 pt-4">
        <dt className="font-semibold">Amount</dt>
        <dd className="font-mono text-2xl font-semibold">
          {peso(pendingDecision.payment.amount)}
        </dd>
      </div>
    </dl>

    <div className="flex flex-wrap justify-end gap-2 mt-7">
      <button
        type="button"
        className="btn-ghost"
        disabled={decisionBusy}
        onClick={() => setPendingDecision(null)}
      >
        Cancel
      </button>

      <button
        type="button"
        className={
          pendingDecision.kind === 'verify'
            ? 'btn-sage'
            : 'btn-rust'
        }
        disabled={decisionBusy}
        onClick={confirmDecision}
        data-testid="confirm-payment-decision"
      >
        {decisionBusy
          ? 'Processing…'
          : pendingDecision.kind === 'verify'
            ? 'Confirm Verification'
            : 'Confirm Rejection'}
      </button>
    </div>
  </Modal>
)}
      {dialog}
    </div>;
}
