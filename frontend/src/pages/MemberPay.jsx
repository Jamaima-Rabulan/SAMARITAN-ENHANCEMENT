import { LiveInput, LiveForm } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';
import { Building2, Landmark, Smartphone, Upload, Wallet } from 'lucide-react';
import { api, apiForm, fmtDate, peso } from '../lib/api';
import { R } from '../lib/validate';
import { FieldError } from '../components/EnrollFields';
export default function MemberPay() {
  const nav = useNavigate();
  const [acct, setAcct] = useState(null);
  const [channels, setChannels] = useState([]);
  const [method, setMethod] = useState('gcash');
  const [amount, setAmount] = useState('');
  const [ref, setRef] = useState('');
  const [file, setFile] = useState(null);
  const [busy, setBusy] = useState(false);
  const [touched, setTouched] = useState({});
  const [server, setServer] = useState({});
  const errs = {
    amount: R.money(amount) || server.amount?.[0],
    reference_number: R.required('Reference number')(ref) || server.reference_number?.[0],
    proof: R.file(file) || server.proof?.[0]
  };
  const show = k => touched[k] ? errs[k] : '';
  const touch = k => setTouched(x => ({
    ...x,
    [k]: true
  }));
  useEffect(() => {
    api('/member/dashboard').then(d => {
      setAcct(d.account);
      setAmount(String(d.account.next_due_amount || d.account.monthly_amount));
    });
    api('/payments/channels').then(setChannels).catch(() => {});
  }, []);
  const submit = async e => {
    e.preventDefault();
    setTouched({
      amount: true,
      reference_number: true,
      proof: true
    });
    const bad = Object.keys(errs).find(k => errs[k]);
    if (bad) {
      document.querySelector(`[data-testid=pay-${bad === 'reference_number' ? 'reference' : bad}-input]`)?.focus();
      return toast.error(errs[bad]);
    }
    const fd = new FormData();
    Object.entries({
      amount,
      payment_method: method,
      reference_number: ref
    }).forEach(([k, v]) => fd.append(k, v));
    fd.append('proof', file);
    setBusy(true);
    try {
      await apiForm('/payments', fd);
      toast.success('Payment submitted. We will verify it within 1 business day.');
      nav('/member/payments');
    } catch (err) {
      setServer(err.fields || {});
      toast.error(err.message);
    } finally {
      setBusy(false);
    }
  };
  if (!acct) return <p className="text-ink-3">{t("Loading\u2026")}</p>;
  const ICON = {
    gcash: Smartphone,
    paymaya: Wallet,
    bank_transfer: Landmark
  };
  return <div className="max-w-4xl" data-testid="member-pay-page">
      <p className="label">{acct.membership_number} · {acct.plan}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Pay an installment")}</h1>
      <div className="grid sm:grid-cols-3 gap-4 mt-8">
        <div className="card p-5"><p className="label">{t("Next due")}</p><p className="font-mono text-xl mt-2">{fmtDate(acct.next_due_date)}</p></div>
        <div className="card p-5"><p className="label">{t("Overdue")}</p><p className={`font-mono text-xl mt-2 ${acct.overdue_months ? 'text-rust' : ''}`}>{acct.overdue_months} mo · {peso(acct.overdue_amount)}</p></div>
        <div className="card p-5" data-testid="pay-penalty-card"><p className="label">{t("Penalty + activation fee")}</p><p className="font-mono text-xl mt-2">{peso(Number(acct.unpaid_penalty_total) + Number(acct.activation_fee_due || 0))}</p>
          <p className="text-xs text-ink-3 mt-1" data-testid="pay-penalty-breakdown">{t("penalty")}{peso(acct.unpaid_penalty_total)}{t("\xB7 activation fee")}{peso(acct.activation_fee_due)}</p></div>
      </div>
      <LiveForm onSubmit={submit} className="card p-6 md:p-8 mt-4 space-y-6">
        <div className="grid sm:grid-cols-3 gap-3">
          {channels.map(({
          code: k,
          name: label,
          number: num,
          account: name
        }) => {
          const Icon = ICON[k];
          return <button type="button" key={k} onClick={() => setMethod(k)} data-testid={`pay-method-${k}`} className={`text-left rounded-2xl border-2 p-4 transition-colors ${method === k ? 'border-brass bg-brass-soft/60' : 'border-ivory-3 bg-white hover:border-brass/50'}`}>
              <div className="flex items-center gap-2 font-medium"><Icon size={16} /> {t(label)}</div>
              <div className="font-mono text-lg mt-2">{num}</div><div className="text-xs text-ink-3">{name}</div>
            </button>;
        })}
        </div>
        <div className="flex items-start gap-3 rounded-2xl bg-ivory p-4 text-sm" data-testid="pay-cash-office-note">
          <Building2 size={18} className="text-brass mt-0.5 shrink-0" />
          <p><b>{t("Cash in office:")}</b>{t("you can also pay in cash at your branch office or to your agent. Staff will record it right away and give you an official receipt, so no upload is needed.")}</p>
        </div>
        <p className="text-sm text-ink-3" data-testid="pay-order-help">{t("Send the exact amount to the account above, then enter the reference number and upload your receipt screenshot. Your payment is applied in this order: activation fee \u2192 penalty \u2192 oldest unpaid months.")}</p>
        <div className="rounded-xl border border-brass/30 bg-brass-soft/30 p-4 text-sm"><strong>Paying in advance?</strong><p className="mt-1 text-ink-3">You can enter an amount covering several installments. After verification, payment is applied to activation fees and penalties first, then the oldest unpaid installments, including future months. It is recorded in your payment history; your monthly plan rate stays the same.</p></div>
        <div className="grid sm:grid-cols-2 gap-4">
          <label><span className="label">{t("Amount (\u20B1)")}</span><LiveInput className="input mt-1.5 font-mono" type="number" required validationLabel="Amount" min="1" step="0.01" value={amount} onChange={e => {
            setAmount(e.target.value);
            touch('amount');
            setServer({});
          }} onBlur={() => touch('amount')} placeholder="₱250.00" data-testid="pay-amount-input" /><FieldError msg={show('amount')} testid="pay-amount-error" /></label>
          <label><span className="label">{t("Reference number")}</span><LiveInput required validationLabel="Reference number" maxLength={100} className="input mt-1.5" value={ref} onChange={e => {
            setRef(e.target.value);
            touch('reference_number');
          }} onBlur={() => touch('reference_number')} placeholder="e.g. 1012 345 678901" data-testid="pay-reference-input" /><FieldError msg={show('reference_number')} testid="pay-reference-error" /></label>
        </div>
        <label className="flex items-center gap-3 rounded-2xl border-2 border-dashed border-ivory-3 bg-white p-5 cursor-pointer hover:border-brass transition-colors" data-testid="pay-proof-dropzone">
          <Upload size={18} className="text-brass" />
          <span className="text-sm">{file ? file.name : 'Upload proof of payment (JPG, PNG, WEBP, or PDF · max 5 MB)'}</span>
          <LiveInput type="file" required accept="image/jpeg,image/png,image/webp,application/pdf" className="hidden" onChange={e => {
          setFile(e.target.files[0] || null);
          touch('proof');
        }} data-testid="pay-proof-input" />
        </label>
        <FieldError msg={show('proof')} testid="pay-proof-error" />
        <button className="btn-ink" disabled={busy} data-testid="pay-submit-button">{busy ? 'Submitting…' : `Submit ${peso(amount)} payment`}</button>
      </LiveForm>
    </div>;
}
