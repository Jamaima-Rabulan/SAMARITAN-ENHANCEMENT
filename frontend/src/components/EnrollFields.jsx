import { LiveInput, LiveSelect } from './LiveFields';
import { TextInput } from './PasswordInput';
import { t } from "../lib/i18n";
import { AlertCircle, Plus, Trash2 } from 'lucide-react';
export const FieldError = ({
  msg,
  testid
}) => msg ? <p className="mt-1.5 flex items-center gap-1.5 text-xs text-rust animate-rise" data-testid={testid} role="alert"><AlertCircle size={13} /> {msg}</p> : null;
export const Field = ({
  label,
  children,
  span,
  error,
  k
}) => <label className={`block ${span ? 'sm:col-span-2' : ''}`}>
    <span className="label">{t(label)}</span>
    <div className="mt-1.5">{children}</div>
    <FieldError msg={error} testid={k ? `enroll-error-${k.replace(/[._]/g, '-')}` : undefined} />
  </label>;
const tid = k => `enroll-${k.replace(/[._]/g, '-')}`;
const cls = bad => `input ${bad ? '!border-rust focus:!ring-rust/15' : ''}`;
export const Input = ({
  f,
  k,
  set,
  testid,
  bad,
  onBlur,
  ...rest
}) => <TextInput data-live-managed className={cls(bad)} aria-invalid={!!bad} value={f[k] ?? ''} onChange={e => set(k, e.target.value)} onBlur={() => onBlur?.(k)} data-testid={testid || tid(k)} {...rest} />;
export const Select = ({
  f,
  k,
  set,
  options,
  testid,
  bad,
  onBlur,
  placeholder = '— Select —'
}) => <LiveSelect className={cls(bad)} aria-invalid={!!bad} value={f[k] ?? ''} onChange={e => set(k, e.target.value)} onBlur={() => onBlur?.(k)} data-testid={testid || tid(k)}>
    <option value="">{placeholder}</option>
    {options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
  </LiveSelect>;
export function PlanCards({
  plans,
  value,
  onPick
}) {
  const peso = n => `₱${Number(n).toLocaleString('en-PH')}`;
  return <div className="enrollment-plan-options" role="group" aria-label="Choose a memorial plan" data-testid="enroll-plan-cards">
      {plans.map(p => <button type="button" key={p.id} aria-pressed={Number(value) === p.id} onClick={() => onPick(p)} data-testid={`enroll-plan-${p.id}`} className={`enrollment-plan-option ${Number(value) === p.id ? 'selected' : ''}`}>
          <span className="enrollment-plan-category">{Number(p.is_senior_promo) === 1 ? t("Senior promo") : Number(p.is_customizable) === 1 ? t("Customizable plan") : t("Monthly plan")}</span><span className="enrollment-plan-radio" aria-hidden="true"/>
          <div className="font-display text-lg">{p.name}</div>
          <div className="font-mono text-xl mt-1">{peso(p.monthly_amount)}<span className="text-xs text-ink-3"> / month · {p.duration_months} months</span></div>
          <div className="text-xs text-ink-3 mt-1">{t("Burial:")} {peso(p.burial_assistance_min)} – {peso(p.burial_assistance_max)}</div>
        </button>)}
    </div>;
}
export function LedgerRows({
  rows,
  setRows
}) {
  const upd = (i, k, v) => setRows(rows.map((r, j) => j === i ? {
    ...r,
    [k]: v
  } : r));
  return <div className="space-y-2" data-testid="enroll-ledger-rows">
      {rows.map((r, i) => <div key={i} className="grid grid-cols-[1fr_1fr_1fr_auto] gap-2">
          <LiveInput className="input !py-2" type="number" min="1" step="0.01" placeholder={t("Amount")} value={r.amount} onChange={e => upd(i, 'amount', e.target.value)} data-testid={`enroll-ledger-amount-${i}`} aria-label={t("Amount")} />
          <LiveInput className="input !py-2" type="date" max={new Date().toLocaleDateString('en-CA')} value={r.payment_date} onChange={e => upd(i, 'payment_date', e.target.value)} data-testid={`enroll-ledger-date-${i}`} />
          <LiveInput className="input !py-2" placeholder={t("OR / ref no.")} value={r.reference_number} onChange={e => upd(i, 'reference_number', e.target.value)} aria-label={t("OR / ref no.")} />
          <button type="button" className="btn-ghost !px-3" onClick={() => setRows(rows.filter((_, j) => j !== i))} aria-label={t("Remove row")}><Trash2 size={14} /></button>
        </div>)}
      <button type="button" className="btn-ghost !py-2" onClick={() => setRows([...rows, {
      amount: '',
      payment_date: '',
      reference_number: ''
    }])} data-testid="enroll-ledger-add">
        <Plus size={14} />{t("Add previous payment")}</button>
    </div>;
}
