import { LiveInput, LiveForm } from './LiveFields';
import { t } from '../lib/i18n';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Search } from 'lucide-react';
import { api, peso } from '../lib/api';
import { R } from '../lib/validate';
import { FieldError } from './EnrollFields';
import Modal from './Modal';

// Staff: search a member in scope and record a cash collection (paid immediately).
export default function RecordCash({ onDone, preselect }) {
  const [q, setQ] = useState('');
  const [list, setList] = useState([]);
  const [member, setMember] = useState(preselect || null);
  const [amount, setAmount] = useState('');
  const [ref, setRef] = useState('');
  const [busy, setBusy] = useState(false);
  const [confirmation, setConfirmation] = useState(null);
  const submitting = useRef(false);

  useEffect(() => {
    setMember(preselect || null);
    setConfirmation(null);
    if (preselect) setAmount(String(preselect.monthly_amount));
  }, [preselect]);

  useEffect(() => {
    if (member) return undefined;
    const timer = setTimeout(() => {
      api(`/staff/members?q=${encodeURIComponent(q)}`)
        .then(setList)
        .catch(() => {});
    }, 250);
    return () => clearTimeout(timer);
  }, [q, member]);

  const review = e => {
    e.preventDefault();
    if (busy || submitting.current) return;
    if (!member?.id) return toast.error('Please select a member.');
    const error = R.money(amount);
    if (error) return toast.error(error);
    const numericAmount = Number(amount);
    if (!Number.isFinite(numericAmount) || numericAmount < 1) {
      return toast.error('Enter a valid amount of at least ₱1.00.');
    }
    // Snapshot the details being approved, so they cannot change mid-submission.
    setConfirmation({
      memberId: member.id,
      memberName: member.full_name,
      membershipNumber: member.membership_number,
      amount: numericAmount,
      reference: ref.trim() || null,
    });
  };

  const save = async () => {
    if (!confirmation || submitting.current) return;
    submitting.current = true;
    setBusy(true);
    try {
      const p = await api('/payments', {
        method: 'POST',
        body: {
          member_id: confirmation.memberId,
          amount: confirmation.amount,
          payment_method: 'cash',
          reference_number: confirmation.reference,
        },
      });
      toast.success(`Cash payment recorded · ${p.receipt_number}`);
      setConfirmation(null);
      setMember(null);
      setAmount('');
      setRef('');
      onDone?.();
    } catch (err) {
      toast.error(err.message);
    } finally {
      submitting.current = false;
      setBusy(false);
    }
  };

  return <>
    <div className="card p-5" data-testid="record-cash-card">
      <p className="font-display text-xl mb-3">{t('Record cash collection')}</p>
      {!member ? <>
        <div className="relative">
          <Search size={15} className="absolute left-3 top-3.5 text-ink-3" />
          <LiveInput className="input !pl-9" placeholder={t('Search name or membership no.')} value={q} onChange={e => setQ(e.target.value)} data-testid="record-cash-search" aria-label={t('Search name or membership no.')} />
        </div>
        <div className="mt-2 max-h-64 overflow-y-auto">
          {list.map(m => <button key={m.id} type="button" onClick={() => {
            setMember(m);
            setAmount(String(m.monthly_amount));
          }} data-testid={`record-cash-member-${m.id}`} className="w-full text-left px-3 py-2 rounded-xl hover:bg-ivory text-sm flex justify-between gap-2">
            <span>{m.full_name} <span className="font-mono text-xs text-ink-3">{m.membership_number}</span></span>
            <span className="text-xs text-ink-3">{m.plan_name}</span>
          </button>)}
        </div>
      </> : <LiveForm onSubmit={review} className="space-y-3">
        <div className="rounded-xl bg-ivory p-3 text-sm flex justify-between" data-testid="record-cash-selected">
          <span>{member.full_name} · <span className="font-mono">{member.membership_number}</span><br />
            <span className="text-ink-3 text-xs">{t('Balance')}{peso(member.balance)} · {member.months_paid}/{member.duration_months}{t('months')}</span>
          </span>
          <button type="button" className="text-xs underline" disabled={busy} onClick={() => setMember(null)}>{t('Change')}</button>
        </div>
        <p className="text-xs text-ink-3">Advance payments are recorded against the member’s account and applied to fees, penalties and the oldest unpaid installments, including future months.</p>
        <LiveInput className="input font-mono" type="number" required validationLabel="Amount" min="1" step="0.01" value={amount} onChange={e => setAmount(e.target.value)} placeholder="₱250.00" data-testid="record-cash-amount" aria-label="₱250.00" />
        <FieldError msg={amount !== '' ? R.money(amount) : ''} testid="record-cash-amount-error" />
        <LiveInput className="input" placeholder={t('Paper OR number (optional)')} value={ref} onChange={e => setRef(e.target.value)} data-testid="record-cash-ref" aria-label={t('Paper OR number (optional)')} />
        <button type="submit" className="btn-ink w-full" disabled={busy} data-testid="record-cash-submit">{`Review ${peso(amount)} cash`}</button>
      </LiveForm>}
    </div>

    {confirmation && <Modal title="Confirm cash collection" onClose={() => { if (!busy) setConfirmation(null); }} testid="record-cash-confirmation">
      <p className="text-sm text-ink-3 mb-5">Review these details carefully. Confirming will immediately record the cash payment.</p>
      <dl className="space-y-3 text-sm">
        <div className="flex justify-between gap-4"><dt className="text-ink-3">Member</dt><dd className="font-medium text-right">{confirmation.memberName}</dd></div>
        <div className="flex justify-between gap-4"><dt className="text-ink-3">Membership no.</dt><dd className="font-mono text-right">{confirmation.membershipNumber}</dd></div>
        <div className="flex justify-between gap-4"><dt className="text-ink-3">Payment method</dt><dd className="text-right">Cash</dd></div>
        <div className="flex justify-between gap-4"><dt className="text-ink-3">Paper OR no.</dt><dd className="text-right">{confirmation.reference || 'Not provided'}</dd></div>
        <div className="flex justify-between gap-4 border-t pt-3"><dt className="font-medium">Amount</dt><dd className="font-mono text-xl font-semibold">{peso(confirmation.amount)}</dd></div>
      </dl>
      <div className="flex flex-wrap justify-end gap-2 mt-6">
        <button type="button" className="btn-ghost" disabled={busy} onClick={() => setConfirmation(null)} data-testid="record-cash-cancel">Cancel</button>
        <button type="button" className="btn-ink" disabled={busy} onClick={save} data-testid="record-cash-confirm">{busy ? 'Recording…' : 'Confirm & Record Payment'}</button>
      </div>
    </Modal>}
  </>;
}
