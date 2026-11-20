import { LiveInput, LiveSelect, LiveForm } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import Modal from '../components/Modal';
export default function Services() {
  const {
    user
  } = useAuth();
  const driver = user.role === 'driver';
  const [rows, setRows] = useState([]),
    [look, setLook] = useState({
      claims: [],
      drivers: []
    }),
    [form, setForm] = useState(null),
    [busy, setBusy] = useState(false);
  const load = () => api('/services').then(setRows).catch(e => toast.error(e.message));
  useEffect(() => {
    load();
    if (!driver) api('/services/lookups').then(setLook).catch(e => toast.error(e.message));
  }, []);
  const save = async e => {
    e.preventDefault();
    setBusy(true);
    try {
      await api('/services', {
        method: 'POST',
        body: form
      });
      setForm(null);
      load();
      toast.success('Service scheduled.');
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const status = async (id, status) => {
    try {
      await api('/services/' + id, {
        method: 'PATCH',
        body: {
          status
        }
      });
      load();
    } catch (e) {
      toast.error(e.message);
    }
  };
  return <div className="max-w-5xl"><div className="flex justify-between gap-4"><h1 className="font-display text-4xl">{driver ? 'My assigned services' : 'Funeral services'}</h1>{!driver && <button className="btn-ink" onClick={() => setForm({})}>{t("Schedule service")}</button>}</div>
 <div className="grid md:grid-cols-2 gap-5 mt-6">{rows.map(r => <article className="card p-6 space-y-2" key={r.id}><h2 className="font-display text-2xl">{r.member}</h2><p>{r.scheduled_date} · {r.status.replaceAll('_', ' ')}</p><p>{t("Driver:")}{r.driver || 'Unassigned'}</p><p>{t("Pickup:")}{r.pickup_venue || 'Contact the branch'}</p><p>{t("Service venue:")}{r.location}</p><p>{r.notes}</p><div className="flex gap-2 flex-wrap">{r.status === 'scheduled' && <button className="btn-ink" onClick={() => status(r.id, 'in_progress')}>{t("Start service")}</button>}{r.status === 'in_progress' && <button className="btn-ink" onClick={() => status(r.id, 'completed')}>{t("Mark completed")}</button>}{!driver && ['scheduled', 'in_progress'].includes(r.status) && <button className="btn-ghost" onClick={() => status(r.id, 'cancelled')}>{t("Cancel service")}</button>}</div></article>)}</div>{!rows.length && <p className="mt-6">{t("No assigned services.")}</p>}
 {form && <Modal onClose={() => setForm(null)}><h2 className="font-display text-2xl mb-4">{t("Schedule funeral service")}</h2><LiveForm onSubmit={save} className="space-y-4"><label className="block">{t("Approved death claim")}<LiveSelect className="input" required value={form.claim_id || ''} onChange={e => setForm({
            ...form,
            claim_id: Number(e.target.value),
            driver_id: ''
          })}><option value="">{t("Select claim")}</option>{look.claims.map(c => <option key={c.id} value={c.id}>#{c.id} · {c.full_name}</option>)}</LiveSelect></label><label className="block">{t("Driver")}<LiveSelect className="input" required value={form.driver_id || ''} onChange={e => setForm({
            ...form,
            driver_id: Number(e.target.value)
          })}><option value="">{t("Select driver")}</option>{look.drivers.filter(d => d.branch_id === look.claims.find(c => c.id === form.claim_id)?.branch_id).map(d => <option key={d.id} value={d.id}>{d.full_name}</option>)}</LiveSelect></label>{[['scheduled_date', 'Date and time', 'datetime-local'], ['pickup_venue', 'Pickup venue'], ['location', 'Service venue'], ['notes', t("Notes")]].map(([k, l, t]) => <label className="block" key={k}>{l}<LiveInput className="input" required={k !== 'notes'} type={t || 'text'} value={form[k] || ''} onChange={e => setForm({
            ...form,
            [k]: e.target.value
          })} /></label>)}<button className="btn-ink" disabled={busy}>{t("Save assignment")}</button></LiveForm></Modal>}
 </div>;
}
