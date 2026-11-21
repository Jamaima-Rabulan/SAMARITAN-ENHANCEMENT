import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ClipboardCheck, MessagesSquare, Users, Wallet } from 'lucide-react';
import { api, peso } from '../lib/api';
import { Charts, StatCards } from '../components/Charts';
import { useAuth } from '../lib/auth';
export default function StaffOverview() {
  const {
    user
  } = useAuth();
  const [d, setD] = useState(null);
  const [s, setS] = useState(null);
  useEffect(() => {
    api('/staff/overview').then(setD).catch(() => {});
    api('/dashboard/stats').then(setS).catch(() => {});
  }, []);
  const cards = d ? [[Users, 'Active members', `${d.active_members} / ${d.total_members}`, 'stat-active-members'], [Wallet, 'Collected this month', peso(d.collected_this_month), 'stat-collected'], [ClipboardCheck, 'AI drafts waiting', d.drafts_waiting, 'stat-drafts-waiting'], [MessagesSquare, 'Chats today', d.chats_today, 'stat-chats-today']] : [];
  return <div className="w-full" data-testid="staff-overview">
      <p className="label">{user.role}{t("overview")}</p>
      <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Good day,")}{user.first_name}.</h1>
      {s && <div className="mt-8 space-y-4"><StatCards cards={s.cards} /><Charts charts={s.charts} /></div>}
      <div className="hidden">
        {cards.map(([Icon, l, v, t], i) => <div key={l} className="card p-5 animate-rise" style={{
        animationDelay: `${i * 70}ms`
      }} data-testid={t}>
            <div className="label flex items-center gap-2"><Icon size={14} /> {l}</div>
            <div className="font-mono text-2xl mt-3">{v}</div>
          </div>)}
      </div>
      <div className={`grid gap-4 mt-6 ${['admin', 'superadmin'].includes(user.role) ? 'md:grid-cols-2' : 'grid-cols-1'}`}>
        <Link to="/assistant" className="block rounded-2xl p-6 bg-ink text-ivory hover:bg-ink-2 transition-colors shadow-sm" data-testid="open-agent-console-link">
          <p className="label !text-brass">{t("AI Agent Console")}</p>
          <p className="font-display text-2xl mt-2 text-ivory">{t("\u201CList members 3+ months overdue and draft reminders.\u201D")}</p>
          <p className="text-sm text-ivory/80 mt-2">{['admin', 'superadmin'].includes(user.role) ? 'The agent prepares drafts; approval happens on one screen.' : 'The agent prepares drafts for your branch; admin approves them before anything changes.'}</p>
        </Link>
        {['admin', 'superadmin'].includes(user.role) && <Link to="/staff/approvals" className="card p-6 hover:border-brass transition-colors" data-testid="open-approvals-link">
            <p className="label">{t("AI Approvals")}</p>
            <p className="font-display text-2xl mt-2">{d?.drafts_waiting ?? '…'} draft(s) waiting</p>
            <p className="text-sm text-ink-3 mt-2">{t("Review, edit, approve, or reject every AI action.")}</p>
          </Link>}
      </div>
    </div>;
}
