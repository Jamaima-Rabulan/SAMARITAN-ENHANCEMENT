import { LiveInput, LiveForm } from './LiveFields';
import { t } from "../lib/i18n";
import { useState } from 'react';
import { toast } from 'sonner';
import { Check, Send, Wallet, X } from 'lucide-react';
import { api } from '../lib/api';
import { useReasonDialog } from './ReasonDialog';
import Modal from './Modal';
import { FieldError } from './EnrollFields';
function ApproveDialog({
  c,
  onClose,
  onSubmit
}) {
  const [amount, setAmount] = useState(String(Number(c.amount_requested || 0) || ''));
  const [note, setNote] = useState('');
  const [err, setErr] = useState('');
  const submit = e => {
    e.preventDefault();
    if (!(Number(amount) > 0)) return setErr('Enter the approved amount.');
    return onSubmit({
      amount_approved: Number(amount),
      note
    });
  };
  return <Modal onClose={onClose} testid="claim-approve-dialog">
      <LiveForm onSubmit={submit}>
        <p className="label">{t("Approve claim")}</p><p className="font-display text-2xl mt-1 pr-8">{c.reference_code}</p>
        <label className="block mt-4"><span className="label">{t("Approved amount (\u20B1)")}</span>
          <LiveInput className={`input mt-1.5 font-mono ${err ? '!border-rust' : ''}`} type="number" required min="1" step="0.01" value={amount} onChange={e => {
          setAmount(e.target.value);
          setErr('');
        }} data-testid="claim-approve-amount" /></label>
        <FieldError msg={err} testid="claim-approve-error" />
        <LiveInput className="input mt-3" placeholder={t("Note (optional)")} value={note} onChange={e => setNote(e.target.value)} data-testid="claim-approve-note" aria-label={t("Note (optional)")} />
        <div className="flex justify-end gap-2 mt-5"><button type="button" className="btn-ghost" onClick={onClose}>{t("Cancel")}</button><button className="btn-sage" data-testid="claim-approve-submit"><Check size={15} />{t("Approve")}</button></div>
      </LiveForm>
    </Modal>;
}

// Shows only the next step this role may take for the claim.
export default function ClaimActions({
  c,
  role,
  onDone,
  compact = false
}) {
  const [ask, dialog] = useReasonDialog();
  const [approving, setApproving] = useState(false);
  const admin = ['admin', 'superadmin'].includes(role);
  const run = async (action, body = {}) => {
    try {
      await api(`/claims/${c.id}/${action}`, {
        method: 'POST',
        body
      });
      toast.success({
        review: 'Reviewed and sent to admin.',
        reject: 'Claim rejected.',
        approve: 'Claim approved.',
        release: 'Marked as released.'
      }[action]);
      setApproving(false);
      onDone();
    } catch (e) {
      toast.error(e.message);
    }
  };
  const reject = async () => {
    const reason = await ask(`Reject ${c.reference_code || 'this claim'}?`);
    if (reason) run('reject', {
      reason
    });
  };
  const btn = compact ? '!px-2.5 !py-1.5' : '';
  const sfx = compact ? `-${c.id}` : '';
  const canReject = role === 'manager' && c.status === 'pending' || admin && ['pending', 'under_review'].includes(c.status);
  return <span className="inline-flex gap-1.5 flex-wrap justify-end">
      {role === 'manager' && c.status === 'pending' && <button className={`btn-sage ${btn}`} onClick={() => run('review')} data-testid={`claim-review${sfx}`} title={t("Review and send to admin")}><Send size={14} />{!compact && ' Review & send to admin'}</button>}
      {admin && ['pending', 'under_review'].includes(c.status) && <button className={`btn-sage ${btn}`} onClick={() => setApproving(true)} data-testid={`claim-approve${sfx}`} title={t("Approve")}><Check size={14} />{!compact && t(" Approve")}</button>}
      {canReject && <button className={`btn-rust ${btn}`} onClick={reject} data-testid={`claim-reject${sfx}`} title={t("Reject")}><X size={14} />{!compact && t(" Reject")}</button>}
      {admin && c.status === 'approved' && <button className={`btn-ink ${btn}`} onClick={() => run('release')} data-testid={`claim-release${sfx}`} title={t("Mark released")}><Wallet size={14} />{!compact && t(" Mark released")}</button>}
      {approving && <ApproveDialog c={c} onClose={() => setApproving(false)} onSubmit={b => run('approve', b)} />}
      {dialog}
    </span>;
}
