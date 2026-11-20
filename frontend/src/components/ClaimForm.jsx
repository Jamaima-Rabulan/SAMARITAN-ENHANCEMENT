import { LiveInput, LiveSelect, LiveForm } from './LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Upload } from 'lucide-react';
import { api, apiForm, peso } from '../lib/api';
import { FieldError } from './EnrollFields';
const today = () => new Date().toLocaleDateString('en-CA');
const L = ({
  label,
  k,
  errs,
  children
}) => <label className="block"><span className="label">{t(label)}</span><div className="mt-1.5">{children}</div><FieldError msg={errs[k]} testid={`claim-error-${k.replace(/_/g, '-')}`} /></label>;
export default function ClaimForm({
  staff,
  onDone
}) {
  const [types, setTypes] = useState(null);
  const [typeError, setTypeError] = useState('');
  const [q, setQ] = useState('');
  const [members, setMembers] = useState([]);
  const [f, setF] = useState({
    member_id: '',
    claim_type: '',
    deceased_name: '',
    date_of_death: '',
    amount_requested: '',
    notes: ''
  });
  const [file, setFile] = useState(null);
  const [errs, setErrs] = useState({});
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    let active = true;
    api('/claims/types').then(data => {
      if (!active) return;
      setTypes(data);
      setF(current => ({ ...current, claim_type: data.death[0]?.code ?? data.assistance[0]?.code ?? '' }));
    }).catch(error => {
      if (active) setTypeError(error.message);
    });
    return () => { active = false; };
  }, []);
  useEffect(() => {
    if (!staff) return undefined;
    const t = setTimeout(() => api(`/members?q=${encodeURIComponent(q)}`).then(r => setMembers(r.slice(0, 30))).catch(() => {}), 250);
    return () => clearTimeout(t);
  }, [q, staff]);
  if (typeError) return <p role="alert" className="text-rust">{typeError}</p>;
  if (!types) return <p className="text-ink-3">{t("Loading\u2026")}</p>;
  const death = types.death.some(t => t.code === f.claim_type);
  const aType = types.assistance.find(t => t.code === f.claim_type);
  const needsDoc = death || !!aType?.requires_attachment;
  const hasClaimTypes = types.death.length > 0 || types.assistance.length > 0;
  if (!hasClaimTypes) return <p role="status" className="text-ink-3">{t(types.death_unavailable_reason || 'No claim types are currently available.')}</p>;
  const set = (k, v) => {
    setF(x => ({
      ...x,
      [k]: v
    }));
    setErrs(e => ({
      ...e,
      [k]: k === 'date_of_death' && v > today() ? 'Date of death cannot be in the future.' : k === 'deceased_name' && !v.trim() ? 'Enter the name of the deceased.' : ''
    }));
  };
  const check = () => {
    const e = {};
    if (!death && !aType) e.claim_type = 'Choose a valid claim or assistance type.';
    if (staff && !f.member_id) e.member_id = 'Choose the member.';
    if (death && !f.deceased_name.trim()) e.deceased_name = 'Enter the name of the deceased.';
    if (death && !f.date_of_death) e.date_of_death = 'Enter the date of death.';
    if (f.date_of_death && f.date_of_death > today()) e.date_of_death = 'Date of death cannot be in the future.';
    if (needsDoc && !file) e.document = death ? 'Upload the death certificate.' : 'Upload the supporting document.';
    if (file && file.size > 5 * 1024 * 1024) e.document = 'File must be 5 MB or smaller.';
    return e;
  };
  const submit = async ev => {
    ev.preventDefault();
    const e = check();
    setErrs(e);
    if (Object.values(e).some(Boolean)) return toast.error(Object.values(e).find(Boolean));
    const fd = new FormData();
    Object.entries(f).forEach(([k, v]) => {
      if (v !== '' && (k !== 'member_id' || staff)) fd.append(k, v);
    });
    if (file) fd.append('document', file);
    setBusy(true);
    try {
      const r = await apiForm('/claims', fd);
      toast.success(`Claim ${r.reference_code} filed. The branch manager will review it.`);
      onDone();
    } catch (x) {
      setErrs(Object.fromEntries(Object.entries(x.fields || {}).map(([k, v]) => [k, v[0]])));
      toast.error(x.message);
    } finally {
      setBusy(false);
    }
  };
  return <LiveForm onSubmit={submit} noValidate className="space-y-4" data-testid="claim-form">
      <div><p className="label">{t("New request")}</p><p className="font-display text-3xl mt-1">{t("File a claim")}</p></div>
      {staff && <div className="grid sm:grid-cols-2 gap-3">
          <L errs={errs} label={t("Find member")} k="search"><LiveInput className="input" placeholder={t("Name or membership no.")} value={q} onChange={e => setQ(e.target.value)} data-testid="claim-member-search" aria-label={t("Name or membership no.")} /></L>
          <L errs={errs} label={t("Member *")} k="member_id"><LiveSelect required validationLabel="Member" className="input" value={f.member_id} onChange={e => {
          set('member_id', e.target.value);
          const m = members.find(x => String(x.id) === e.target.value);
          if (m && !f.deceased_name) set('deceased_name', m.full_name);
        }} data-testid="claim-member-select" aria-label="claim member select">
            <option value="">{t("Choose\u2026")}</option>{members.map(m => <option key={m.id} value={m.id}>{m.full_name} · {m.membership_number}</option>)}</LiveSelect></L>
        </div>}
      {types.death_unavailable_reason && <p role="status" className="text-sm text-ink-3">{t(types.death_unavailable_reason)}</p>}
      <L errs={errs} label={t("Type *")} k="claim_type"><LiveSelect className="input" value={f.claim_type} onChange={e => set('claim_type', e.target.value)} data-testid="claim-type-select" aria-label="claim type select">
        {types.death.length > 0 && <optgroup label={t("Death claims")}>{types.death.map(t => <option key={t.code} value={t.code}>{t.name}</option>)}</optgroup>}
        <optgroup label={t("Assistance")}>{types.assistance.map(t => <option key={t.code} value={t.code}>{t.name} · {peso(t.default_amount)}</option>)}</optgroup></LiveSelect></L>
      {death && <div className="grid sm:grid-cols-2 gap-3">
          <L errs={errs} label={t("Name of deceased *")} k="deceased_name"><LiveInput required validationLabel="Name of deceased" maxLength={200} className="input" value={f.deceased_name} onChange={e => set('deceased_name', e.target.value)} data-testid="claim-deceased-name" aria-label="claim deceased name" /></L>
          <L errs={errs} label={t("Date of death *")} k="date_of_death"><LiveInput className="input" type="date" required max={today()} value={f.date_of_death} onChange={e => set('date_of_death', e.target.value)} data-testid="claim-date-of-death" aria-label="claim date of death" /></L>
        </div>}
      <div className="grid sm:grid-cols-2 gap-3">
        <L errs={errs} label={t("Amount requested (\u20B1)")} k="amount_requested"><LiveInput className="input font-mono" type="number" min="1" step="0.01" placeholder={aType ? String(aType.default_amount) : 'Plan benefit'} value={f.amount_requested} onChange={e => set('amount_requested', e.target.value)} data-testid="claim-amount" aria-label={aType ? String(aType.default_amount) : 'Plan benefit'} /></L>
        <L errs={errs} label={t("Notes")} k="notes"><LiveInput className="input" value={f.notes} maxLength={1000} onChange={e => set('notes', e.target.value)} placeholder={t("Anything staff should know")} data-testid="claim-notes" aria-label={t("Anything staff should know")} /></L>
      </div>
      <label className={`flex items-center gap-3 rounded-2xl border-2 border-dashed bg-white p-4 cursor-pointer hover:border-brass transition-colors ${errs.document ? 'border-rust' : 'border-ivory-3'}`} data-testid="claim-document-dropzone">
        <Upload size={18} className="text-brass" />
        <span className="text-sm">{file ? file.name : `${death ? 'Upload death certificate' : 'Upload supporting document'}${needsDoc ? ' *' : ' (optional)'} · JPG, PNG, WEBP or PDF · max 5 MB`}</span>
        <LiveInput type="file" required={needsDoc} accept="image/jpeg,image/png,image/webp,application/pdf" className="hidden" onChange={e => {
        setFile(e.target.files[0] || null);
        setErrs(x => ({
          ...x,
          document: ''
        }));
      }} data-testid="claim-document-input" />
      </label>
      <FieldError msg={errs.document} testid="claim-error-document" />
      <button className="btn-ink w-full" disabled={busy} data-testid="claim-submit-button">{busy ? 'Filing…' : 'File claim'}</button>
    </LiveForm>;
}
