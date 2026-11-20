import { LiveInput, LiveSelect, LiveTextarea, LiveForm } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import Modal from '../components/Modal';
export default function Transfers() {
  const {
    user
  } = useAuth();
  const member = user.role === 'customer';
  const [data, setData] = useState({
      members: [],
      beneficiaries: [],
      transfers: []
    }),
    [form, setForm] = useState(null),
    [kind, setKind] = useState('transfer'),
    [decision, setDecision] = useState(null),
    [busy, setBusy] = useState(false);
  const load = () => api('/transfers').then(setData).catch(e => toast.error(e.message));
  useEffect(() => {
    load();
  }, []);
  const save = async e => {
    e.preventDefault();
    setBusy(true);
    try {
      await api(kind === 'beneficiary' ? '/beneficiaries' : '/transfers', {
        method: 'POST',
        body: form
      });
      setForm(null);
      load();
      toast.success('Saved.');
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const decide = async e => {
    e.preventDefault();
    setBusy(true);
    try {
      await api('/transfers/' + decision.id, {
        method: 'PATCH',
        body: decision
      });
      setDecision(null);
      load();
      toast.success('Transfer decision saved.');
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  return <div className="max-w-5xl"><h1 className="font-display text-4xl">{t("Beneficiaries and plan transfers")}</h1>{member && <><p className="mt-3">{t("A transfer moves access to the plan and its payment history to your named beneficiary after administrator approval. The beneficiary must have an active member account in their own name.")}</p><div className="flex gap-3 my-5">{['beneficiary', 'transfer'].map(k => <button className="btn-ink" key={k} onClick={() => {
          setKind(k);
          setForm({
            member_id: data.members[0]?.id
          });
        }}>{k === 'beneficiary' ? 'Add beneficiary' : 'Request transfer'}</button>)}</div><h2 className="font-display text-2xl mt-6">{t("Named beneficiaries")}</h2>{data.beneficiaries.map(b => <p className="card p-3 mt-2" key={b.id}>{b.full_name} · {b.relationship}</p>)}</>}
 <h2 className="font-display text-2xl mt-8">{t("Transfer requests")}</h2>{data.transfers.map(t => <article className="card p-5 mt-4" key={t.id}><p>{t("Plan #")}{t.member_id} → {t.beneficiary || t("Beneficiary")} · {t.status}</p><p>{t.reason}</p><p>{t.decision_reason}</p>{!member && t.status === 'pending' && <button className="btn-ink mt-3" onClick={() => setDecision({
        id: t.id,
        status: 'approved',
        identity_verified: false,
        decision_reason: ''
      })}>{t("Review request")}</button>}</article>)}{!data.transfers.length && <p className="mt-4">{t("No transfer requests.")}</p>}
 {form && <Modal onClose={() => setForm(null)}><h2 className="font-display text-2xl mb-4">{kind === 'beneficiary' ? 'Add beneficiary' : 'Request plan transfer'}</h2><LiveForm className="space-y-4" onSubmit={save}><label className="block">{t("Plan")}<LiveSelect className="input" required value={form.member_id || ''} onChange={e => setForm({
            ...form,
            member_id: Number(e.target.value),
            beneficiary_id: ''
          })}><option value="">{t("Select")}</option>{data.members.map(m => <option key={m.id} value={m.id}>{m.membership_number}</option>)}</LiveSelect></label>
 {kind === 'transfer' ? <><label className="block">{t("Beneficiary")}<LiveSelect className="input" required value={form.beneficiary_id || ''} onChange={e => setForm({
              ...form,
              beneficiary_id: Number(e.target.value)
            })}><option value="">{t("Select")}</option>{data.beneficiaries.filter(b => b.member_id === form.member_id).map(b => <option key={b.id} value={b.id}>{b.full_name}</option>)}</LiveSelect></label><label className="block">{t("Beneficiary account email")}<LiveInput className="input" type="email" required value={form.recipient_email || ''} onChange={e => setForm({
              ...form,
              recipient_email: e.target.value
            })} /></label><label className="block">{t("Reason")}<LiveTextarea className="input" required value={form.reason || ''} onChange={e => setForm({
              ...form,
              reason: e.target.value
            })} /></label></> : <>{[['full_name', t("Full name")], ['relationship', t("Relationship")], ['contact_phone', t("Contact phone")], ['contact_email', 'Contact email']].map(([k, l]) => <label className="block" key={k}>{l}<LiveInput className="input" required={['full_name', 'relationship'].includes(k)} type={k === 'contact_email' ? 'email' : k === 'contact_phone' ? 'tel' : 'text'} value={form[k] || ''} onChange={e => setForm({
              ...form,
              [k]: e.target.value
            })} /></label>)}</>}
 <button disabled={busy} className="btn-ink">{t("Submit")}</button></LiveForm></Modal>}
 {decision && <Modal onClose={() => setDecision(null)}><h2 className="font-display text-2xl mb-4">{t("Review transfer")}</h2><LiveForm className="space-y-4" onSubmit={decide}><p>{t("Verify the beneficiary\u2019s identity, ownership, and consent before approving.")}</p><label className="block">{t("Decision")}<LiveSelect className="input" value={decision.status} onChange={e => setDecision({
            ...decision,
            status: e.target.value
          })}><option value="approved">{t("Approve")}</option><option value="rejected">{t("Reject")}</option></LiveSelect></label><label className="block">{t("Reason")}<LiveTextarea className="input" required value={decision.decision_reason} onChange={e => setDecision({
            ...decision,
            decision_reason: e.target.value
          })} /></label><label className="flex gap-3"><LiveInput type="checkbox" required checked={decision.identity_verified} onChange={e => setDecision({
            ...decision,
            identity_verified: e.target.checked
          })} />{t("I reviewed the identity and supporting details.")}</label><button disabled={busy} className="btn-ink">{t("Save decision")}</button></LiveForm></Modal>}
 </div>;
}
