import { LiveInput } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { Search, UserPlus } from 'lucide-react';
import { api, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import RecordCash from '../components/RecordCash';
import { Charts, StatCards } from '../components/Charts';
import DataTable from '../components/DataTable';
export default function AgentHome() {
  const {
    user
  } = useAuth();
  const [q, setQ] = useState('');
  const [clients, setClients] = useState([]);
  const [pick, setPick] = useState(null);
  const [unremitted, setUnremitted] = useState(null);
  const [stats, setStats] = useState(null);
  useEffect(() => {
    api('/dashboard/stats').then(setStats).catch(() => {});
  }, [unremitted]);
  const load = useCallback(() => {
    api(`/staff/members?q=${encodeURIComponent(q)}`).then(setClients).catch(e => toast.error(e.message));
    api('/agent/remit').then(d => setUnremitted(d.payments)).catch(() => {});
  }, [q]);
  useEffect(() => {
    const t = setTimeout(load, 250);
    return () => clearTimeout(t);
  }, [load]);
  const cash = unremitted ? unremitted.reduce((s, p) => s + Number(p.amount), 0) : 0;
  return <div className="max-w-6xl" data-testid="agent-home">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div><p className="label">{t("Field agent")}</p><h1 className="font-display text-4xl sm:text-5xl mt-2">Magandang araw, {user.first_name}.</h1></div>
        <Link to="/enroll/new" className="btn-ink" data-testid="agent-enroll-link"><UserPlus size={16} />{t("Enroll a client")}</Link>
      </div>
      {stats && <div className="mt-8 space-y-4"><StatCards cards={stats.cards} /><Charts charts={stats.charts} /></div>}
      <Link to="/agent/remit" className="card p-5 mt-4 flex flex-wrap justify-between items-center gap-3 hover:border-brass transition-colors" data-testid="agent-unremitted-card">
        <div><p className="label">{t("Cash on hand, not yet remitted")}</p><p className="font-mono text-2xl mt-1">{peso(cash)}</p></div>
        <span className="text-sm text-ink-3">{unremitted?.length ?? '…'} payment(s) · Remit to branch manager →</span>
      </Link>
      <div className="grid lg:grid-cols-[1fr_340px] gap-6 mt-6">
        <DataTable testid="agent-clients" title={t("My clients")} columns={[{
        key: 'name',
        label: t("Client"),
        text: c => `${c.full_name} (${c.membership_number})`,
        render: c => <>{c.full_name}<div className="font-mono text-[11px] text-ink-3">{c.membership_number}</div></>
      }, {
        key: 'plan',
        label: t("Plan"),
        text: c => c.plan_name
      }, {
        key: 'paid',
        label: t("Paid"),
        text: c => `${c.months_paid}/${c.duration_months} mo`
      }, {
        key: 'due',
        label: t("Next due"),
        text: c => fmtDate(c.next_due_date),
        className: 'whitespace-nowrap'
      }, {
        key: 'status',
        label: t("Status"),
        text: c => c.status,
        render: c => <span className={c.status === 'active' ? 'text-sage-2' : 'text-rust'}>{c.status}</span>
      }, {
        key: 'act',
        print: false,
        className: 'text-right',
        render: c => <button className="btn-ghost !py-1.5 whitespace-nowrap" onClick={() => setPick(c)} data-testid={`agent-collect-${c.id}`}>{t("Collect")}{peso(c.monthly_amount)}</button>
      }]} rows={clients} empty={t("No clients found.")} details={c => ({
        title: c.full_name,
        subtitle: `${c.membership_number} · ${c.plan_name}`,
        fields: [['Status', c.status], ['Monthly', peso(c.monthly_amount)], ['Months paid', `${c.months_paid} of ${c.duration_months}`], ['Next due', fmtDate(c.next_due_date)], ['Balance', peso(c.balance)], ['Penalty', peso(c.penalty_amount)]],
        extra: <button className="btn-ink" onClick={() => setPick(c)} data-testid="agent-client-details-collect">{t("Collect payment")}</button>
      })} toolbar={<div className="relative"><Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-ink-3" />
            <LiveInput className="input !py-1.5 !pl-8 !w-56" placeholder={t("Search my clients")} value={q} onChange={e => setQ(e.target.value)} data-testid="agent-client-search" aria-label={t("Search my clients")} /></div>} />
        <div><RecordCash preselect={pick} onDone={() => {
          setPick(null);
          load();
        }} /></div>
      </div>
    </div>;
}
