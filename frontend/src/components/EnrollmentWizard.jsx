import { LiveInput, LiveSelect } from './LiveFields';
import { beneficiaryShares } from '../lib/beneficiaryShares';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ArrowLeft, ArrowRight, Check } from 'lucide-react';
import { api, peso } from '../lib/api';
import { AGREEMENT } from '../lib/agreement';
import { Field, FieldError, Input, LedgerRows, PlanCards, Select } from './EnrollFields';
import { R, firstError } from '../lib/validate';
import SignaturePad from './SignaturePad';
import PlanAssistant from './PlanAssistant';
import './Enrollment.css';
const BLANK = {
  plan_id: '',
  branch_id: '',
  start_date: new Date().toLocaleDateString('en-CA'),
  duration_months: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  age: '',
  date_of_birth: '',
  gender: '',
  civil_status: '',
  religion: '',
  educational_attainment: '',
  occupation: '',
  contact_info: '',
  'address.street': '',
  'address.barangay': '',
  'address.city': '',
  'address.province': '',
  'address.zip_code': '',
  'b1.full_name': '',
  'b1.relationship': '',
  'b1.contact_phone': '',
  'b1.share_percentage': '100',
  'b2.full_name': '',
  'b2.relationship': '',
  'b2.contact_phone': '',
  'b2.share_percentage': '',
  password: '',
  password2: '',
  'sec.full_name': '',
  'sec.relationship': '',
  'sec.contact_info': '',
  'sec.password': '',
  agent_id: '',
  agreement_accepted: false,
  signature_data_url: ''
};

// mode: public | customer | agent | manager | admin
export default function EnrollmentWizard({
  mode,
  branchId,
  initialPlanId,
  onDone
}) {
  const staff = ['agent', 'manager', 'admin'].includes(mode);
  const needsAccount = mode !== 'customer';
  const [f, setF] = useState({
    ...BLANK,
    branch_id: branchId ? String(branchId) : '',
    start_date: new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date())
  });
  const [plans, setPlans] = useState([]);
  const [branches, setBranches] = useState([]);
  const [agents, setAgents] = useState([]);
  const [ledger, setLedger] = useState([]);
  const [legacy, setLegacy] = useState(false);
  const today = () => new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  const [preview, setPreview] = useState('');
  const [step, setStep] = useState(0);
  const [busy, setBusy] = useState(false);
  const [touched, setTouched] = useState({});
  const [serverErr, setServerErr] = useState({});
  const set = (k, v) => {
    setF(x => ({
      ...x,
      [k]: v
    }));
    setTouched(x => ({
      ...x,
      [k]: true
    }));
    setServerErr(x => ({
      ...x,
      [k]: ''
    }));
  };
  const plan = plans.find(p => p.id === Number(f.plan_id));
  useEffect(() => {
    let active = true;
    api('/public/plans').then(rows => {
      if (!active) return;
      setPlans(rows);
      const initialPlan = mode === 'public' && rows.find(row => String(row.id) === initialPlanId);
      if (initialPlan) {
        setF(current => current.plan_id ? current : {
          ...current,
          plan_id: initialPlan.id,
          duration_months: String(initialPlan.duration_months),
        });
      }
    }).catch(error => { if (active) toast.error(error.message); });
    api('/public/branches').then(setBranches);
    if (staff && mode !== 'agent') api('/staff/agents').then(setAgents).catch(() => {});
    return () => { active = false; };
  }, [staff, mode, initialPlanId]);
  useEffect(() => {
    if (f.branch_id) api(`/public/membership-preview?branch_id=${f.branch_id}`).then(d => setPreview(d.preview_id)).catch(() => setPreview(''));
  }, [f.branch_id]);
  const RULES = [{
    plan_id: R.required('Plan'),
    branch_id: R.required('Branch'),
    duration_months: [R.required('Duration'), v => [36,60,120].includes(Number(v)) ? '' : 'Select a valid duration.'],
    start_date: v => staff && legacy ? !v ? 'Enter the original membership date.' : v > today() ? 'Date of membership cannot be in the future.' : '' : ''
  }, {
    first_name: R.required('First name'),
    last_name: R.required('Last name'),
    date_of_birth: [R.required('Date of birth'), R.past],
    age: [R.required('Age'), R.range(0, 120, 'Age')],
    gender: R.required('Gender'),
    civil_status: R.required('Civil status'),
    religion: R.required('Religion'),
    educational_attainment: R.required('Educational attainment'),
    occupation: R.required('Occupation')
  }, {
    contact_info: R.contact(!needsAccount),
    'address.street': R.required('Street / Sitio / Purok'),
    'address.barangay': R.required('Barangay'),
    'address.city': R.required('City / Municipality'),
    'address.province': R.required('Province'),
    'address.zip_code': [R.required('ZIP code'), v => /^\d{4}$/.test(v) ? '' : 'Enter a four-digit Philippine ZIP code.']
  }, {
    'b1.full_name': R.required('Beneficiary name'),
    'b1.relationship': R.required('Relationship'),
    'b1.contact_phone': [R.required('Beneficiary phone'), R.phone],
    'b2.relationship': v => f['b2.full_name'].trim() ? R.required('Relationship')(v) : '',
    'b2.contact_phone': v => f['b2.full_name'].trim() ? R.required('Beneficiary phone')(v) || R.phone(v) : R.phone(v),
    'b1.share_percentage': [R.required('Share'), R.range(0, 100, 'Share')],
    'b2.share_percentage': v => f['b2.full_name'].trim() ? R.required('Share')(v) || R.range(0,100,'Share')(v) : ''
  }, {
    ...(needsAccount ? {
      password: [R.required('Password'), R.minLen(6, 'Password')],
      password2: v => v === f.password ? '' : 'Passwords do not match.'
    } : {}),
    'sec.contact_info': R.contact(true),
    'sec.password': v => f['sec.full_name'] && f['sec.contact_info'] && !v ? 'Set a password for the emergency account.' : R.minLen(6, 'Password')(v)
  }, ...(staff ? [{}] : []), {
    agreement_accepted: v => v ? '' : 'Please accept the membership agreement.',
    signature_data_url: v => v ? '' : 'Please sign the agreement.'
  }];
  const NAMES = ['Plan & branch', 'Personal info', 'Address & contact', 'Beneficiaries', needsAccount ? 'Account' : 'Emergency contact', ...(staff ? ['Agent & ledger'] : []), 'Agreement & sign'];
  const STEPS = NAMES.map(n => [n]);
  const shares = beneficiaryShares(f);
  const live = {
    ...firstError(Object.assign({}, ...RULES), f),
    ...(shares.error ? { beneficiaries: shares.error } : {}),
    ...Object.fromEntries(Object.entries(serverErr).filter(([, v]) => v))
  };
  const shown = k => touched[k] ? live[k] : '';
  const touch = k => setTouched(x => ({
    ...x,
    [k]: true
  }));
  const PH = {
    first_name: 'Juan',
    middle_name: 'Santos',
    last_name: 'Dela Cruz',
    age: 'e.g. 45',
    religion: 'e.g. Roman Catholic',
    educational_attainment: 'e.g. College graduate',
    occupation: 'e.g. Farmer',
    contact_info: '09171234567 or juan@email.com',
    'address.street': 'e.g. Purok 4, Sitio Malinis',
    'address.barangay': 'e.g. Poblacion',
    'address.city': 'e.g. Bongabong',
    'address.province': 'e.g. Oriental Mindoro',
    'address.zip_code': 'e.g. 5211',
    'b1.relationship': 'e.g. Spouse',
    'b2.relationship': 'e.g. Son',
    'b1.contact_phone': '09171234567',
    'b2.contact_phone': '09171234567',
    'b1.share_percentage': '50',
    'b2.share_percentage': '50',
    'b2.full_name': 'e.g. Pedro Dela Cruz',
    password: 'At least 6 characters',
    password2: 'Type the password again',
    'sec.full_name': 'e.g. Ana Dela Cruz',
    'sec.relationship': 'e.g. Daughter',
    'sec.contact_info': '09171234567 or ana@email.com',
    'sec.password': 'At least 6 characters',
  };
  const ip = k => ({
    f,
    k,
    set,
    onBlur: touch,
    bad: !!shown(k),
    placeholder: PH[k]
  });
  const last = step === STEPS.length - 1;
  const next = () => {
    if (step === 3 && shares.error) {
      setTouched(x => ({ ...x, beneficiaries: true }));
      return toast.error(shares.error);
    }
    const keys = Object.keys(RULES[step]).filter(k => live[k]);
    if (keys.length) {
      setTouched(x => ({
        ...x,
        ...Object.fromEntries(Object.keys(RULES[step]).map(k => [k, true]))
      }));
      setTimeout(() => document.querySelector(`[data-testid="enroll-${keys[0].replace(/[._]/g, '-')}"]`)?.focus(), 50);
      return toast.error(live[keys[0]]);
    }
    if (!last) return setStep(step + 1);
    const invalidStep = RULES.findIndex(r => Object.keys(r).some(k => live[k]));
    if (invalidStep >= 0) { setStep(invalidStep); setTouched(x => ({...x,...Object.fromEntries(Object.keys(RULES[invalidStep]).map(k => [k,true]))})); return toast.error('Complete the required fields before submitting.'); }
    submit();
  };
  const submit = async () => {
    if (shares.error) { setStep(3); setTouched(x => ({ ...x, beneficiaries: true })); toast.error(shares.error); return; }
    const pick = pre => Object.fromEntries(Object.entries(f).filter(([k]) => k.startsWith(`${pre}.`)).map(([k, v]) => [k.split('.')[1], v]));
    const body = {
      ...Object.fromEntries(Object.entries(f).filter(([k, v]) => !k.includes('.') && v !== '' && k !== 'password2')),
      address: pick('address'),
      beneficiaries: [pick('b1'), pick('b2')].filter(b => b.full_name?.trim()),
      secondary: f['sec.full_name'] ? pick('sec') : undefined,
      start_date: staff && legacy ? f.start_date : today(),
      ...(staff ? {is_legacy: legacy} : {}),
      previous_payments: staff && legacy ? ledger.filter(r => Number(r.amount) > 0) : undefined
    };
    if (mode === 'agent') delete body.agent_id;
    if (!needsAccount) {
      delete body.password;
    }
    setBusy(true);
    try {
      const res = await api(mode === 'public' ? '/public/enroll' : '/enroll', {
        method: 'POST',
        body
      });
      toast.success(`Enrolled! Membership No. ${res.membership_number}`);
      onDone(res);
    } catch (e) {
      const map = k => k.replace(/^beneficiaries\.(\d)\./, (_, i) => `b${Number(i) + 1}.`).replace(/^secondary\./, 'sec.');
      const fe = Object.fromEntries(Object.entries(e.fields || {}).map(([k, v]) => [map(k), v[0]]));
      setServerErr(fe);
      setTouched(x => ({
        ...x,
        ...Object.fromEntries(Object.keys(fe).map(k => [k, true]))
      }));
      const at = fe.beneficiaries ? 3 : RULES.findIndex(r => Object.keys(fe).some(k => k in r));
      if (at >= 0) setStep(at);
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const bene = n => <div className="rounded-2xl border border-ivory-3 bg-white p-4">
      <p className="font-medium mb-3">{t("Beneficiary")}{n} {n === 1 ? '(primary)' : '(optional)'}</p>
      <div className="grid sm:grid-cols-2 gap-3">
        <Field label={`Full name${n === 1 ? ' *' : ''}`} k={`b${n}.full_name`} error={shown(`b${n}.full_name`)}><Input {...ip(`b${n}.full_name`)} placeholder="e.g. Maria Dela Cruz" /></Field>
        <Field label={`${t("Relationship")}${n===1 || f[`b${n}.full_name`].trim() ? " *" : ""}`} k={`b${n}.relationship`} error={shown(`b${n}.relationship`)}><Input {...ip(`b${n}.relationship`)} placeholder="e.g. Spouse" /></Field>
        <Field label={`${t("Contact phone")}${n===1 || f[`b${n}.full_name`].trim() ? " *" : ""}`} k={`b${n}.contact_phone`} error={shown(`b${n}.contact_phone`)}><Input {...ip(`b${n}.contact_phone`)} /></Field>
        <Field label={t("Share %")} k={`b${n}.share_percentage`} error={shown(`b${n}.share_percentage`)}><Input {...ip(`b${n}.share_percentage`)} type="number" min="0" max="100" step="0.01" /></Field>
      </div>
    </div>;
  const pickPlan = selected => {
    set('plan_id', selected.id);
    set('duration_months', String(selected.duration_months));
  };
  const pages = [<div className="space-y-5" key="p0">
      {staff && <div className="rounded-xl border border-ivory-3 bg-ivory p-4"><label className="flex gap-3 items-start text-sm"><LiveInput type="checkbox" checked={legacy} onChange={e => { setLegacy(e.target.checked); set('start_date', today()); if (!e.target.checked) setLedger([]); }} data-testid="enroll-legacy-toggle"/><span><strong>Legacy account</strong><span className="block text-xs text-ink-3 mt-1">Use only for an existing membership from the paper records. This enables its original membership date and previous payments.</span></span></label></div>}
      {mode === 'public' && <PlanAssistant plans={plans} onPick={pickPlan} />}
      <PlanCards plans={plans} value={f.plan_id} onPick={pickPlan} />
      <FieldError msg={shown('plan_id')} testid="enroll-error-plan" /><p className="text-xs text-ink-3 leading-relaxed">The selected plan’s official monthly rate applies. You can pay future installments in advance through your account after enrollment.</p>
      <div className="grid sm:grid-cols-2 gap-4">
        <Field label={t("Branch *")}>
          <LiveSelect className="input" value={f.branch_id} onChange={e => set('branch_id', e.target.value)} disabled={mode === 'manager' || mode === 'agent'} data-testid="enroll-branch-id" aria-label="enroll branch id">
            <option value="">{t("\u2014 Select your branch \u2014")}</option>
            {branches.map(b => <option key={b.id} value={b.id}>{b.name}{b.city ? ` · ${b.city}` : ''}</option>)}
          </LiveSelect>
          <FieldError msg={shown('branch_id')} testid="enroll-error-branch" />
        </Field>
        <Field label={t("Date of membership")} k="start_date" error={shown('start_date')}><Input {...ip('start_date')} f={{...f,start_date:staff && legacy ? f.start_date : today()}} type="date" readOnly={!staff || !legacy} min={!staff || !legacy ? today() : undefined} max={today()} /><p className="text-xs text-ink-3 mt-2">{staff && legacy ? 'Use the original membership date, up to today.' : 'Fixed to today for new enrollments (Philippine time).'}</p></Field>
        <Field label={t("Duration *")} k="duration_months" error={shown('duration_months')}><Select {...ip('duration_months')} options={[['36', '36 months (3 years — Senior)'], ['60', '60 months (5 years)'], ['120', '120 months (10 years)']]} /></Field>
        <Field label={t("Membership no. (preview)")}><LiveInput className="input font-mono bg-ivory" readOnly value={preview || 'Select a branch'} data-testid="enroll-membership-preview" aria-label="enroll membership preview" /></Field>

      </div>
    </div>, <div className="grid sm:grid-cols-3 gap-4" key="p1">
      <Field label={t("First name *")} k="first_name" error={shown('first_name')}><Input {...ip('first_name')} /></Field>
      <Field label={t("Middle name (optional)")} k="middle_name" error={shown('middle_name')}><Input {...ip('middle_name')} /></Field>
      <Field label={t("Last name *")} k="last_name" error={shown('last_name')}><Input {...ip('last_name')} /></Field>
      <Field label={t("Date of birth *")} k="date_of_birth" error={shown('date_of_birth')}><Input {...ip('date_of_birth')} type="date" /></Field>
      <Field label={t("Age *")} k="age" error={shown('age')}><Input {...ip('age')} type="number" min="0" max="120" /></Field>
      <Field label={t("Gender *")} k="gender" error={shown('gender')}><Select {...ip('gender')} options={[['male', 'Male'], ['female', 'Female'], ['other', 'Other']]} /></Field>
      <Field label={t("Civil status *")} k="civil_status" error={shown('civil_status')}><Select {...ip('civil_status')} options={['single', 'married', 'widowed', 'separated', 'divorced'].map(v => [v, v[0].toUpperCase() + v.slice(1)])} /></Field>
      <Field label={t("Religion *")} k="religion" error={shown('religion')}><Input {...ip('religion')} /></Field>
      <Field label={t("Educational attainment *")} k="educational_attainment" error={shown('educational_attainment')}><Input {...ip('educational_attainment')} /></Field>
      <Field label={t("Occupation *")} k="occupation" error={shown('occupation')}><Input {...ip('occupation')} /></Field>
    </div>, <div className="grid sm:grid-cols-2 gap-4" key="p2">
      <Field label={t("Street / Sitio / Purok *")} span k="address.street" error={shown('address.street')}><Input {...ip('address.street')} /></Field>
      <Field label="Barangay *" k="address.barangay" error={shown('address.barangay')}><Input {...ip('address.barangay')} /></Field>
      <Field label={t("City / Municipality *")} k="address.city" error={shown('address.city')}><Input {...ip('address.city')} /></Field>
      <Field label={t("Province *")} k="address.province" error={shown('address.province')}><Input {...ip('address.province')} /></Field>
      <Field label={t("ZIP code *")} k="address.zip_code" error={shown('address.zip_code')}><Input {...ip('address.zip_code')} /></Field>
      {needsAccount && <Field label={t("Email or phone number *")} span k="contact_info" error={shown('contact_info')}><Input {...ip('contact_info')} /></Field>}
    </div>, <div className="space-y-3" key="p3"><p className="text-sm text-ink-3">Shares for the named beneficiaries must add up to 100%. For one beneficiary, enter 100%; for two, split the share (for example, 50% each).</p>{bene(1)}{bene(2)}<div role="status" aria-live="polite" className={`rounded-xl border p-4 text-sm ${shares.error ? 'border-rust text-rust' : 'border-sage text-sage'}`}>Total allocated: <strong>{shares.total}% / 100%</strong>{shares.error && <p className="mt-1">{shares.error}</p>}</div><FieldError msg={shown('beneficiaries')} testid="enroll-error-beneficiaries" /></div>, <div className="space-y-5" key="p4">
      {needsAccount && <div className="grid sm:grid-cols-2 gap-4">
          <p className="sm:col-span-2 text-sm text-ink-3">{staff ? 'Set the client\u2019s login password (share it with the client).' : 'You will use this to view payments online.'}</p>
          <Field label={t("Password * (min 6)")} k="password" error={shown('password')}><Input {...ip('password')} type="password" /></Field>
          <Field label={t("Confirm password *")} k="password2" error={shown('password2')}><Input {...ip('password2')} type="password" /></Field>
        </div>}
      <div className="rounded-2xl border border-brass/40 bg-brass-soft/40 p-4">
        <p className="font-medium">{t("Secondary emergency account (optional, recommended)")}</p>
        <p className="text-xs text-ink-3 mb-3">{t("A trusted family member who can sign in on the member's behalf after a death claim is approved.")}</p>
        <div className="grid sm:grid-cols-2 gap-3">
          <Field label={t("Full name")} k="sec.full_name" error={shown('sec.full_name')}><Input {...ip('sec.full_name')} /></Field>
          <Field label={t("Relationship")} k="sec.relationship" error={shown('sec.relationship')}><Input {...ip('sec.relationship')} placeholder="e.g. Daughter" /></Field>
          <Field label={t("Email or phone")} k="sec.contact_info" error={shown('sec.contact_info')}><Input {...ip('sec.contact_info')} /></Field>
          <Field label="Password" k="sec.password" error={shown('sec.password')}><Input {...ip('sec.password')} type="password" /></Field>
        </div>
      </div>
    </div>, ...(staff ? [<div className="space-y-5" key="p5">
        {mode !== 'agent' && <Field label={t("Assigned agent (leave empty for walk-in)")}>
            <LiveSelect className="input" value={f.agent_id} onChange={e => set('agent_id', e.target.value)} data-testid="enroll-agent-id" aria-label="enroll agent id">
              <option value="">{t("Walk-in (no agent)")}</option>
              {agents.map(a => <option key={a.id} value={a.id}>{a.full_name}</option>)}
            </LiveSelect>
          </Field>}
        <div>
          <p className="label mb-2">{t("Previous payments from the paper ledger (old clients only)")}</p>
          {legacy ? <LedgerRows rows={ledger} setRows={setLedger} /> : <p className="text-sm text-ink-3">Previous payments are available only for a legacy account. New memberships start today.</p>}
        </div>
      </div>] : []), <div className="space-y-4" key="p6">
      <div className="rounded-2xl border border-ivory-3 bg-white p-4 max-h-56 overflow-y-auto text-sm leading-relaxed text-ink-2" data-testid="enroll-agreement-text">
        <p className="font-medium mb-2">{t("Membership Agreement (Kasunduan ng mga Miyembro)")}</p>
        {AGREEMENT.map(l => <p key={l} className="mb-1">{l}</p>)}
      </div>
      <label className="flex gap-3 text-sm items-start">
        <LiveInput type="checkbox" className="mt-1 h-4 w-4 accent-[#2F6F6A]" checked={f.agreement_accepted} onChange={e => set('agreement_accepted', e.target.checked)} data-testid="enroll-agreement-checkbox" />{t("I, the undersigned, acknowledge and agree to fulfill my obligations to Samaritan Funeral Services and abide by the rules stated above.")}</label>
      <FieldError msg={shown('agreement_accepted')} testid="enroll-error-agreement" />
      <div>
        <span className="label">{t("E-signature *")}</span>
        <div className="mt-1.5"><SignaturePad value={f.signature_data_url} onChange={v => set('signature_data_url', v)} /></div>
        <FieldError msg={shown('signature_data_url')} testid="enroll-error-signature-data-url" />
      </div>
    </div>];
  const descriptions = [
    'Choose a plan and the branch that will handle your membership.',
    'Enter your details as they should appear in your membership records.',
    'Add your address and a contact number or email we can reach you at.',
    'Name your beneficiaries and allocate exactly 100% of the shares.',
    needsAccount ? 'Set up your sign-in details and optional emergency contact.' : 'Add an optional emergency contact for your membership.',
    ...(staff ? ['Assign an agent and record previous payments, when applicable.'] : []),
    'Read the agreement, confirm your consent, and sign before submitting.'
  ];
  const monthly = Number(plan?.monthly_amount || 0);
  const months = Number(f.duration_months || plan?.duration_months || 0);
  const selectedBranch = branches.find(b => Number(b.id) === Number(f.branch_id));
  return <div className="enrollment-layout" data-testid="enrollment-wizard">
    <section className="enrollment-form-panel" aria-label="Membership form">
      <div className="enrollment-progress-heading"><span>Step {step + 1} of {STEPS.length}</span><span>{Math.round((step + 1) / STEPS.length * 100)}% of steps reached</span></div>
      <div className="enrollment-progress-track" role="progressbar" aria-label="Enrollment steps" aria-valuemin={1} aria-valuemax={STEPS.length} aria-valuenow={step + 1}><span style={{width:`${(step + 1) / STEPS.length * 100}%`}}/></div>
      <div className="enrollment-step-heading"><h2 className="font-display" data-testid="enroll-step-title">{STEPS[step][0]}</h2><p>{descriptions[step]}</p></div>
      <div className="enrollment-step-body animate-rise" key={step}>{pages[step]}</div>
      <div className="enrollment-form-footer">
        <button type="button" className="btn-ghost" onClick={() => setStep(step - 1)} disabled={step === 0 || busy} data-testid="enroll-back-button"><ArrowLeft size={15}/>{t('Back')}</button>
        <span className="enrollment-footer-note">{last ? 'Review your details before submitting.' : 'Your application is submitted only on the final step.'}</span>
        <button type="button" className={last ? 'btn-sage' : 'btn-ink'} onClick={next} disabled={busy} data-testid={last ? 'enroll-submit-button' : 'enroll-next-button'}>{last ? busy ? 'Submitting…' : 'Submit enrollment' : t('Next')} {!last && <ArrowRight size={15}/>}</button>
      </div>
    </section>
    <aside className="enrollment-sidebar" aria-label="Enrollment overview">
      <section className="enrollment-steps-panel"><p className="label">YOUR APPLICATION</p><ol data-testid="enroll-steps">{STEPS.map(([name],i)=><li key={name} className={i===step ? 'current' : i<step ? 'complete' : ''} aria-current={i===step ? 'step' : undefined}><button type="button" onClick={()=>setStep(i)} disabled={i>step || busy} aria-label={`${name}${i<step ? ' (completed, edit)' : i===step ? ' (current)' : ' (upcoming)'}`}><span className="enrollment-step-number">{i<step ? <Check size={13}/> : i+1}</span><span>{name}<small>{i<step ? 'Completed · edit' : i===step ? 'In progress' : 'Upcoming'}</small></span></button></li>)}</ol></section>
      <section className="enrollment-summary" data-testid="enroll-plan-summary"><p className="label">YOUR PLAN SUMMARY</p>{plan ? <><h3>{plan.name}</h3><p className="enrollment-summary-price">{peso(monthly)}<span> / month</span></p><dl><div><dt>Payment term</dt><dd>{months} months</dd></div><div><dt>Total installments</dt><dd>{peso(monthly * months)}</dd></div><div><dt>Branch</dt><dd>{selectedBranch?.name || 'Not selected yet'}</dd></div></dl><p className="enrollment-summary-note">Installment total excludes any additional fees or penalties under the agreement.</p></> : <><h3>Start with a plan.</h3><p className="enrollment-summary-note">Select a plan to see your monthly installment and payment term here.</p></>}</section>
      <p className="enrollment-help">Take your time. You can return to a previous step to review your details before submitting.</p>
    </aside>
  </div>;
}
