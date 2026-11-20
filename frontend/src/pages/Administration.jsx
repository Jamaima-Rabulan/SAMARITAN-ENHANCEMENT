import { LiveInput, LiveSelect, LiveTextarea, LiveForm } from '../components/LiveFields';
import { TextInput } from '../components/PasswordInput';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { api, apiForm } from '../lib/api';
import { useAuth } from '../lib/auth';
import Modal from '../components/Modal';
const FIELDS = {
  promotions: [['plan_id', 'Related plan', 'plan'], ['title', 'Title'], ['description', 'Promo details and conditions', 'textarea'], ['starts_at', 'Starts', 'datetime-local'], ['ends_at', 'Ends', 'datetime-local'], ['is_active', 'Active', 'boolean']],
  users: [['first_name', 'First name'], ['last_name', 'Last name'], ['email', 'Email', 'email'], ['password', 'New password', 'password'], ['role_id', 'Role', 'role'], ['branch_id', 'Branch', 'branch'], ['is_active', 'Active', 'boolean']],
  branches: [['code', 'Code'], ['name', 'Name'], ['address', 'Address'], ['city', 'City'], ['province', 'Province'], ['contact_phone', 'Phone'], ['manager_id', 'Manager', 'manager'], ['is_active', 'Active', 'boolean']],
  plans: [['name', 'Name'], ['image_url', 'Plan photo URL (HTTPS or /images/filename.jpg)'], ['description', 'Inclusions and plan guide', 'textarea'], ['monthly_amount', 'Monthly amount', 'number'], ['duration_months', 'Term in months', 'number'], ['burial_assistance_min', 'Minimum assistance', 'number'], ['burial_assistance_max', 'Maximum assistance', 'number'], ['status', 'Status', 'status']]
};
const names = {
  promotions: 'Promotions',
  users: 'Users',
  branches: 'Branches',
  plans: 'Plans',
  settings: 'Settings',
  audit: 'Audit logs'
};
export default function Administration() {
  const {
    user
  } = useAuth();
  const tabs = user.role === 'superadmin' ? Object.keys(names) : ['plans', 'promotions'];
  const [tab, setTab] = useState(tabs[0]),
    [rows, setRows] = useState([]),
    [form, setForm] = useState(null),
    [look, setLook] = useState({
      plans: [],
      roles: [],
      branches: [],
      managers: []
    }),
    [settings, setSettings] = useState({}),
    [filter, setFilter] = useState({}),
    [busy, setBusy] = useState(false);
  const load = async () => {
    try {
      const d = await api('/administration/' + tab + (tab === 'audit' ? '?' + new URLSearchParams(filter) : ''));
      if (tab === 'settings') setSettings(d);else setRows(d);
    } catch (e) {
      toast.error(e.message);
    }
  };
  useEffect(() => {
    api('/administration/lookups').then(setLook).catch(e => toast.error(e.message));
  }, []);
  useEffect(() => {
    setRows([]);
    load();
  }, [tab]);
  const save = async e => {
    e.preventDefault();
    setBusy(true);
    try {
      const body = {
        ...form
      };
      delete body.id;
      if (tab === 'promotions') {
        body.starts_at = body.starts_at ? new Date(body.starts_at).toISOString() : null;
        body.ends_at = body.ends_at ? new Date(body.ends_at).toISOString() : null;
      }
      if (!body.password) delete body.password;
      await api('/administration/' + tab + (form.id ? '/' + form.id : ''), {
        method: form.id ? 'PATCH' : 'POST',
        body
      });
      setForm(null);
      await load();
      toast.success('Saved.');
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  const [resetTarget, setResetTarget] = useState(null);
  const [resetPassword, setResetPassword] = useState('');
  const reset = id => { setResetTarget(id); setResetPassword(''); };
  const confirmReset = async event => {
    event.preventDefault(); setBusy(true);
    try {
      await api(`/administration/users/${resetTarget}/reset-2fa`, { method: 'POST', body: { password: resetPassword } });
      setResetTarget(null); setResetPassword('');
      toast.success(t('Authenticator reset. The user will enroll again at next sign-in.'));
    } catch (error) { toast.error(error.message); }
    finally { setBusy(false); }
  };
  const uploadPhoto = async (id, file) => {
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) { toast.error('Choose a photo smaller than 5 MB.'); return; }
    setBusy(true);
    try { const body = new FormData(); body.append('photo', file); await apiForm(`/administration/plans/${id}/photo`, body); await load(); toast.success('Plan photo updated.'); }
    catch (error) { toast.error(error.message); }
    finally { setBusy(false); }
  };
  const editableDate = value => {
    if (!value) return '';
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  };
  return <div className="max-w-6xl"><h1 className="font-display text-4xl">{t("Administration")}</h1><div className="flex gap-3 my-6 flex-wrap">{tabs.map(tabKey => <button className={tab === tabKey ? 'btn-ink' : 'btn-ghost'} key={tabKey} onClick={() => setTab(tabKey)}>{t(names[tabKey])}</button>)}</div>
 {tab === 'settings' ? <LiveForm className="card p-5 space-y-4" onSubmit={async e => {
      e.preventDefault();
      try {
        await api('/administration/settings', {
          method: 'PATCH',
          body: settings
        });
        toast.success('Settings saved.');
      } catch (e) {
        toast.error(e.message);
      }
    }}>{Object.entries(settings).map(([k, v]) => <label key={k} className="block">{k.replaceAll('_', ' ')}<TextInput className="input mt-1" required={k === 'reminder_days_before'} value={v ?? ''} onChange={e => setSettings({
          ...settings,
          [k]: e.target.value
        })} /></label>)}<button className="btn-ink">{t("Save settings")}</button></LiveForm> : <>
 {tab === 'audit' ? <LiveForm className="flex gap-2 flex-wrap my-4" onSubmit={e => {
        e.preventDefault();
        load();
      }}>{['user', 'action', 'from', 'to'].map(k => <label key={k}>{k}<TextInput className="input" type={['from', 'to'].includes(k) ? 'date' : 'text'} value={filter[k] || ''} onChange={e => setFilter({
            ...filter,
            [k]: e.target.value
          })} /></label>)}<button className="btn-ink">{t("Search")}</button></LiveForm> : <button className="btn-ink mb-5" onClick={() => setForm({
        is_active: true,
        status: 'active',
        duration_months: 60,
        monthly_amount: 150,
        branch_id: null,
        manager_id: null
      })}>{t("Add")}{tab.slice(0, -1)}</button>}
 <div className="overflow-x-auto card"><table className="w-full text-sm"><thead><tr>{(tab === 'audit' ? [t("Date"), 'User', 'Action', 'Record'] : ['Name', 'Details', t("Status"), 'Actions']).map(k => <th className="p-3 text-left" key={k}>{k}</th>)}</tr></thead><tbody>{rows.map(r => <tr key={r.id} className="border-t border-ivory-3">{tab === 'audit' ? <><td className="p-3">{r.created_at}</td><td>{r.user_email}</td><td>{r.action}</td><td>{r.table_name} #{r.record_id}</td></> : <><td className="p-3">{r.full_name || r.name || r.title}</td><td>{r.email || r.code || r.description}</td><td>{r.status || (r.is_active ? t("Active") : 'Archived / disabled')}</td><td><button className="btn-ghost" onClick={() => setForm({
                    ...r,
                    is_active: !!r.is_active,
                    starts_at: editableDate(r.starts_at), ends_at: editableDate(r.ends_at)
                  })}>{t("Edit")}</button>{tab === 'plans' && <label className={`btn-ghost cursor-pointer ${busy ? 'opacity-50 pointer-events-none' : ''}`}>Upload photo<LiveInput className="sr-only" type="file" aria-label={`Upload photo for ${r.name}`} accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={event => { uploadPhoto(r.id, event.target.files?.[0]); event.target.value = ''; }}/></label>}{tab === 'users' && <button className="btn-ghost" onClick={() => reset(r.id)}>{t("Reset 2FA")}</button>}</td></>}</tr>)}</tbody></table>{!rows.length && <p className="p-5">{t("No records.")}</p>}</div></>}
 {form && <Modal title={form.id ? 'Edit record' : 'Add record'} onClose={() => setForm(null)}><LiveForm onSubmit={save} className="space-y-4">{(FIELDS[tab] || []).map(([k, label, type]) => {
          const choices = type === 'plan' ? look.plans : type === 'role' ? look.roles : type === 'branch' ? look.branches : type === 'manager' ? look.managers : null;
          return <label key={k} className="block">{t(label)}{type === 'boolean' ? <TextInput className="ml-3" type="checkbox" checked={!!form[k]} onChange={e => setForm({
              ...form,
              [k]: e.target.checked
            })} /> : choices ? <LiveSelect className="input" required={type === 'role'} value={form[k] ?? ''} onChange={e => setForm({
              ...form,
              [k]: e.target.value ? Number(e.target.value) : null
            })}><option value="">{t("Select")}</option>{choices.map(c => <option key={c.id} value={c.id}>{c.name || c.full_name}</option>)}</LiveSelect> : type === 'status' ? <LiveSelect className="input" value={form[k] || 'active'} onChange={e => setForm({
              ...form,
              [k]: e.target.value
            })}>{['active', 'inactive', 'archived'].map(v => <option key={v}>{v}</option>)}</LiveSelect> : type === 'textarea' ? <LiveTextarea validationLabel={label} className="input" required value={form[k] || ''} onChange={e => setForm({
              ...form,
              [k]: e.target.value
            })} /> : <TextInput className="input" maxLength={['first_name', 'last_name', 'password'].includes(k) ? 100 : k === 'email' ? 255 : k === 'image_url' ? 500 : undefined} validationLabel={label} validation={k === 'image_url' ? 'image-url' : k === 'duration_months' ? 'term' : undefined} validationError={k === 'ends_at' && form.ends_at && form.starts_at && form.ends_at <= form.starts_at ? 'End date must be after the start date.' : k === 'burial_assistance_max' && form[k] !== '' && form[k] != null && Number(form[k]) < Number(form.burial_assistance_min) ? 'Maximum assistance must be at least the minimum assistance.' : ''} type={k === 'contact_phone' ? 'tel' : type || 'text'} min={type === 'number' ? (['monthly_amount', 'duration_months'].includes(k) ? 1 : 0) : undefined} step={type === 'number' && k !== 'duration_months' ? '0.01' : undefined} minLength={type === 'password' ? 12 : undefined} required={!['password', 'branch_id', 'manager_id', 'contact_phone', 'address', 'city', 'province', 'starts_at', 'ends_at', 'image_url'].includes(k) || !form.id && k === 'password'} value={form[k] ?? ''} onChange={e => setForm({
              ...form,
              [k]: e.target.value
            })} />}</label>;
        })}<button disabled={busy} className="btn-ink">{t("Save")}</button></LiveForm></Modal>}
 {resetTarget !== null && <Modal title={t('Reset 2FA')} onClose={() => { setResetTarget(null); setResetPassword(''); }}>
   <LiveForm className="space-y-4" onSubmit={confirmReset}>
     <p>{t('Enter your own password to reset this authenticator. The user will set it up again at their next sign-in.')}</p>
     <label className="block">{t('Your password')}<TextInput type="password" autoComplete="current-password" className="input mt-2" required value={resetPassword} onChange={e => setResetPassword(e.target.value)}/></label>
     <button type="submit" className="btn-ink" disabled={busy}>{t('Reset 2FA')}</button>
   </LiveForm>
 </Modal>}
 </div>;
}
