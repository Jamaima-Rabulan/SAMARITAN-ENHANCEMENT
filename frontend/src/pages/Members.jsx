import { LiveInput, LiveSelect } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { Award, Search } from 'lucide-react';
import { api, fmtDate, peso } from '../lib/api';
import DataTable from '../components/DataTable';
const STATUS = ['', 'active', 'inactive', 'fully_paid', 'suspended', 'cancelled'];
const TONE = {
  active: 'bg-sage-soft text-sage-2',
  fully_paid: 'bg-brass-soft text-brass-2',
  inactive: 'bg-rust-soft text-rust'
};
export const MemberStatus = ({
  s
}) => <span className={`rounded-full px-2 py-0.5 text-[11px] whitespace-nowrap ${TONE[s] || 'bg-ivory-2'}`}>{(s || '').replace('_', ' ')}</span>;
function MemberExtra({
  id
}) {
  const [d, setD] = useState(null);
  useEffect(() => {
    api(`/members/${id}`).then(setD).catch(e => toast.error(e.message));
  }, [id]);
  if (!d) return <p className="text-xs text-ink-3">{t("Loading full record\u2026")}</p>;
  const p = d.personal || {};
  const a = d.address || {};
  return <div className="space-y-5 text-sm" data-testid="member-details-extra">
      {d.member.status === 'fully_paid' && <Link to={`/certificate/${id}`} className="btn-ink" data-testid="member-details-certificate-link"><Award size={15} />{t("Plan certificate")}</Link>}
      <div><p className="label mb-2">{t("Personal")}</p><p>{[p.gender, p.civil_status, p.age && `${p.age} yrs`, p.occupation, p.religion].filter(Boolean).join(' · ') || '—'}</p>
        <p className="text-ink-3">{[a.street, a.barangay, a.city, a.province].filter(Boolean).join(', ') || 'No address on file'}</p></div>
      <div><p className="label mb-2">{t("Beneficiaries")}</p>{d.beneficiaries.length ? d.beneficiaries.map(b => <p key={b.full_name}>{b.full_name} <span className="text-ink-3">· {b.relationship || '—'} · {b.share_percentage}%</span></p>) : <p className="text-ink-3">{t("None")}</p>}</div>
      <div><p className="label mb-2">{t("Payment schedule")}</p>
        <div className="max-h-64 overflow-y-auto rounded-xl bg-ivory p-3 space-y-1" data-testid="member-details-schedule">
          {d.schedule.map(s => <div key={s.month_number} className="flex justify-between text-xs"><span>{t("Month")}{s.month_number} · {fmtDate(s.due_date)}</span><span className={s.status === 'paid' ? 'text-sage-2' : s.status === 'overdue' ? 'text-rust' : ''}>{peso(s.paid_amount)} / {peso(s.expected_amount)} · {s.status}</span></div>)}
        </div></div>
    </div>;
}
export default function Members() {
  const [rows, setRows] = useState([]);
  const [q, setQ] = useState('');
  const [status, setStatus] = useState('');
  useEffect(() => {
    const t = setTimeout(() => api(`/members?q=${encodeURIComponent(q)}&status=${status}`).then(setRows).catch(e => toast.error(e.message)), 250);
    return () => clearTimeout(t);
  }, [q, status]);
  const columns = [{
    key: 'name',
    label: t("Member"),
    text: m => `${m.full_name} (${m.membership_number})`,
    render: m => <>{m.full_name}<div className="font-mono text-[11px] text-ink-3">{m.membership_number}</div></>
  }, {
    key: 'plan',
    label: t("Plan"),
    text: m => m.plan_name
  }, {
    key: 'branch',
    label: t("Branch"),
    text: m => m.branch_name
  }, {
    key: 'agent',
    label: t("Agent"),
    text: m => m.agent_name || 'Walk-in'
  }, {
    key: 'paid',
    label: t("Months paid"),
    text: m => `${m.months_paid}/${m.duration_months}`
  }, {
    key: 'balance',
    label: t("Balance"),
    text: m => peso(m.balance),
    className: 'font-mono'
  }, {
    key: 'due',
    label: t("Next due"),
    text: m => fmtDate(m.next_due_date),
    className: 'whitespace-nowrap'
  }, {
    key: 'status',
    label: t("Status"),
    text: m => m.status.replace('_', ' '),
    render: m => <MemberStatus s={m.status} />
  }];
  const details = m => ({
    title: m.full_name,
    subtitle: `${m.membership_number} · ${m.plan_name}`,
    fields: [['Status', m.status.replace('_', ' ')], ['Branch', m.branch_name], ['Agent', m.agent_name || 'Walk-in'], ['Contact', m.email], ['Enrolled', fmtDate(m.enrollment_date)], ['Start date', fmtDate(m.start_date)], ['Monthly', peso(m.monthly_amount)], ['Months paid', `${m.months_paid} of ${m.duration_months}`], ['Total paid', peso(m.total_paid)], ['Plan total', peso(m.total_amount)], ['Penalty', peso(m.penalty_amount)], ['Activation fee', peso(m.activation_fee_due)], ['Balance', peso(m.balance)], ['Next due', fmtDate(m.next_due_date)]],
    extra: <MemberExtra id={m.id} />
  });
  return <div className="max-w-6xl" data-testid="members-page">
      <p className="label">{t("Records")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Members")}</h1>
      <div className="mt-8">
        <DataTable testid="members" title={t("Members")} subtitle={status ? `Status: ${status}` : 'All statuses'} columns={columns} rows={rows} details={details} empty={t("No members match.")} toolbar={<>
            <div className="relative"><Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-ink-3" />
              <LiveInput className="input !py-1.5 !pl-8 !w-56" placeholder={t("Name or membership no.")} value={q} onChange={e => setQ(e.target.value)} data-testid="members-search" aria-label={t("Name or membership no.")} /></div>
            <LiveSelect className="input !py-1.5 !w-auto" value={status} onChange={e => setStatus(e.target.value)} data-testid="members-status-filter" aria-label="members status filter">
              {STATUS.map(s => <option key={s} value={s}>{s ? s.replace('_', ' ') : 'All statuses'}</option>)}</LiveSelect></>} />
      </div>
    </div>;
}
