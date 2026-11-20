import { useUnreadNotifications } from '../components/Layout';
import { LiveSelect } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { AlertTriangle, Award, Bell, CalendarClock, CircleDollarSign, ClipboardCheck } from 'lucide-react';
import { api, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import { useChatSessions } from '../lib/useChatSessions';
import ChatPanel from '../components/ChatPanel';
import { Link } from 'react-router-dom';
import { Charts } from '../components/Charts';
const STATUS = {
  proposed: 'bg-brass-soft text-brass-2',
  executed: 'bg-sage-soft text-sage-2',
  rejected: 'bg-rust-soft text-rust',
  failed: 'bg-rust-soft text-rust',
  approved: 'bg-sage-soft text-sage-2'
};
function Stat({
  icon: Icon,
  label,
  value,
  sub,
  tone = '',
  testid
}) {
  return <div className="card p-5 animate-rise" data-testid={testid}>
      <div className="flex items-center gap-2 label"><Icon size={14} /> {t(label)}</div>
      <div className={`font-mono text-2xl mt-3 ${tone}`}>{value}</div>
      {sub && <div className="text-xs text-ink-3 mt-1">{sub}</div>}
    </div>;
}
function Ring({
  done,
  total
}) {
  const pct = total ? Math.min(1, done / total) : 0;
  const c = 2 * Math.PI * 52;
  return <svg viewBox="0 0 120 120" className="h-36 w-36" data-testid="plan-progress-ring">
      <circle cx="60" cy="60" r="52" fill="none" stroke="#E3DCCD" strokeWidth="10" />
      <circle cx="60" cy="60" r="52" fill="none" stroke="#B08D57" strokeWidth="10" strokeLinecap="round" strokeDasharray={c} strokeDashoffset={c * (1 - pct)} transform="rotate(-90 60 60)" style={{
      transition: 'stroke-dashoffset 1s ease'
    }} />
      <text x="60" y="58" textAnchor="middle" className="font-mono" fontSize="22" fill="#0E1B2C">{done}</text>
      <text x="60" y="78" textAnchor="middle" fontSize="10" fill="#33445C">{`of ${total} months`}</text>
    </svg>;
}
export default function MemberDashboard() {
  const {
    user
  } = useAuth();
  const [d, setD] = useState(null);
  const notes = useUnreadNotifications();
  const [err, setErr] = useState('');
  const [stats, setStats] = useState(null);
  const {
    active
  } = useChatSessions();
  const load = useCallback(() => {
    api('/member/dashboard').then(setD).catch(e => setErr(e.message));
    api('/dashboard/stats').then(setStats).catch(() => {});
  }, []);
  useEffect(load, [load]);
  if (err) return <div className="card p-8" data-testid="member-dashboard-error">{err}</div>;
  if (!d) return <div className="text-ink-3" data-testid="member-dashboard-loading">{t("Loading your plan\u2026")}</div>;
  const a = d.account;
const remainingInstallments = Math.max(
  0,
  Number(a.total_amount || 0) - Number(a.total_paid || 0)
);

const unpaidPenalty = Number(a.unpaid_penalty_total || 0);
const activationFee = Number(a.activation_fee_due || 0);

const totalOutstanding =
  remainingInstallments + unpaidPenalty + activationFee;
  return <div className="grid xl:grid-cols-[1fr_420px] gap-8" data-testid="member-dashboard">{d.memberships?.length > 1 && <label className="block max-w-md mb-6 xl:col-span-2">{t('Choose your plan')}<LiveSelect className="input mt-2" value={a.member_id} onChange={e => { localStorage.setItem('sam_member_id', e.target.value); window.location.reload(); }}>{d.memberships.map(member => <option key={member.id} value={member.id}>{member.membership_number}</option>)}</LiveSelect></label>}
      <div className="min-w-0">
        <p className="label">{a.membership_number} · {a.branch}</p>
        <h1 className="font-display text-4xl sm:text-5xl mt-2">Magandang araw, {user.first_name}.</h1>
        <div className="mt-8 card p-6 md:p-8 flex flex-col md:flex-row gap-8 items-center">
          <Ring done={a.months_paid} total={a.duration_months} />
          <div className="flex-1">
            <div className="flex items-center gap-2"><span className="font-display text-2xl">{a.plan}</span>
              <span className={`rounded-full px-2.5 py-0.5 text-[11px] uppercase tracking-wider ${a.status === 'active' ? 'bg-sage-soft text-sage-2' : 'bg-rust-soft text-rust'}`} data-testid="member-status-badge">{a.status}</span></div>
            <p className="text-sm mt-2" data-testid="member-monthly-due">
              {t('Regular monthly due')} <strong className="font-mono">{peso(a.monthly_amount)}</strong>
            </p>
            <p className="text-sm text-ink-3 mt-1">Agent {a.agent || '—'} · Burial assistance {peso(a.burial_assistance_range[0])}–{peso(a.burial_assistance_range[1])}</p>
            <p className="text-sm text-ink-3 mt-1">{t("Paid so far")} <span className="font-mono text-ink">{peso(a.total_paid)}</span> {t("of")} {peso(a.total_amount)}</p>
            {['active', 'fully_paid'].includes(a.status) && <Link to={`/plan-upgrades?membership=${a.member_id}`} className="btn-ghost mt-4">Request a plan upgrade</Link>}
            {a.status === 'fully_paid' && <Link to={`/certificate/${a.member_id}`} className="btn-ink mt-4" data-testid="member-certificate-link"><Award size={15} />{t("View & print plan certificate")}</Link>}
          </div>
        </div>
        <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
          <Stat icon={CircleDollarSign} label="Total plan balance" value={peso(a.balance_including_penalty)} sub="Remaining balance across the plan" testid="stat-balance" />
          <Stat icon={CalendarClock} label="Earliest unpaid due date" value={fmtDate(a.next_due_date)} sub={a.next_due_amount != null ? `${peso(a.next_due_amount)} remaining on this installment` : ''} testid="stat-next-due" />
          <Stat icon={AlertTriangle} label="Total overdue dues" value={peso(a.overdue_amount)} sub={`${a.overdue_months} overdue installments`} tone={a.overdue_months ? 'text-rust' : ''} testid="stat-overdue" />
          <Stat icon={AlertTriangle} label="Unpaid penalty" value={peso(a.unpaid_penalty_total)} sub={<>
            <span className="block">Activation fee due {peso(a.activation_fee_due)}</span>
            {Number(a.cleared_penalty_total) > 0 && <span className="block mt-2" data-testid="cleared-penalty-total">
              Previously cleared penalties <strong className="font-mono">{peso(a.cleared_penalty_total)}</strong>
            </span>}
          </>} testid="stat-penalty" />
        </div>
<div className="card p-6 mt-4" data-testid="payment-breakdown">
  <h2 className="font-display text-2xl mb-4">
    Payment Breakdown
  </h2>

  <div className="space-y-3 text-sm">
    <div className="flex justify-between gap-3">
      <span>Monthly installment</span>
      <strong className="font-mono">{peso(a.monthly_amount)}</strong>
    </div>

    <div className="flex justify-between gap-3">
      <span>Payment term</span>
      <span>{a.duration_months} months</span>
    </div>

    <hr />

    <div className="flex justify-between gap-3">
      <span>Total plan amount</span>
      <span className="font-mono">{peso(a.total_amount)}</span>
    </div>

    <div className="flex justify-between gap-3">
      <span>Less: Payments credited to installments</span>
      <span className="font-mono">− {peso(a.total_paid)}</span>
    </div>

    <div className="flex justify-between gap-3 font-semibold">
      <span>Remaining installments</span>
      <span className="font-mono">{peso(remainingInstallments)}</span>
    </div>

    <hr />

<div className="space-y-2 rounded-xl border border-ink/10 p-4">
  <h3 className="font-semibold">Penalty Breakdown</h3>

  <p className="text-xs text-ink-3">
    Penalty rule: ₱100 for every full block of 3 overdue installments.
  </p>

  <div className="flex justify-between gap-3">
    <span>Total recorded penalty assessed</span>
    <strong className="font-mono">
      {peso(
        Number(a.cleared_penalty_total || 0) +
        Number(a.penalties?.reduce(
          (sum, p) => sum + Number(p.amount || 0), 0
        ) || 0)
      )}
    </strong>
  </div>

  <div className="flex justify-between gap-3">
    <span>Previously cleared penalties</span>
    <span className="font-mono">
      {peso(a.cleared_penalty_total)}
    </span>
  </div>

  <div className="flex justify-between gap-3 font-semibold">
    <span>Unpaid penalty</span>
    <span className="font-mono">{peso(unpaidPenalty)}</span>
  </div>
</div>

<div className="space-y-2 rounded-xl border border-ink/10 p-4">
  <h3 className="font-semibold">Activation Fee Breakdown</h3>

  <p className="text-xs text-ink-3">
    Activation fee rule: ₱100 when an active account becomes inactive.
  </p>

  <div className="flex justify-between gap-3 font-semibold">
    <span>Activation fee currently due</span>
    <span className="font-mono">{peso(activationFee)}</span>
  </div>

  <p className="text-xs text-ink-3">
    A zero balance means no activation fee is currently outstanding.
    Historical activation fee payments are not separately itemized.
  </p>
</div>





  
    <hr />

    <div className="flex justify-between gap-3 text-lg font-bold">
      <span>Total outstanding balance</span>
      <span className="font-mono">{peso(totalOutstanding)}</span>
    </div>

    <p className="text-xs text-ink-3 mt-3">
      Payments are applied first to outstanding activation fees,
      then penalties, then the oldest unpaid installments.
      Overdue installments are already included in the
      remaining installment balance.
    </p>
  </div>
</div>
        {a.status === 'inactive' && <div className="card p-6 mt-4 border-rust/40 bg-rust-soft/40" data-testid="reactivate-card">
            <div className="flex flex-wrap justify-between items-start gap-4">
              <div><p className="label !text-rust">{t("Your account is inactive")}</p><p className="font-display text-2xl mt-1">{t("Amount to reactivate")}</p>
                <p className="font-mono text-3xl mt-2" data-testid="reactivate-amount">{peso(a.amount_to_reactivate)}</p></div>
              <Link to="/member/pay" className="btn-ink" data-testid="reactivate-pay-link">{t("Pay now")}</Link>
            </div>
            <dl className="mt-4 divide-y divide-rust/15 border-y border-rust/15 text-sm" data-testid="reactivate-breakdown">
              <div className="flex justify-between gap-3 py-2">
                <dt>Overdue monthly dues ({a.overdue_months} installments)</dt><dd className="font-mono">{peso(a.overdue_amount)}</dd>
              </div>
              <div className="flex justify-between gap-3 py-2">
                <dt>Unpaid penalty</dt><dd className="font-mono">{peso(a.unpaid_penalty_total)}</dd>
              </div>
              <div className="flex justify-between gap-3 py-2">
                <dt>Activation fee due</dt><dd className="font-mono">{peso(a.activation_fee_due)}</dd>
              </div>
            </dl>
            <p className="text-sm mt-4" data-testid="reactivate-formula">
              <strong>Reactivation total</strong>{' '}
              <span className="font-mono">{peso(a.overdue_amount)} + {peso(a.unpaid_penalty_total)} + {peso(a.activation_fee_due)} = {peso(a.amount_to_reactivate)}</span>
            </p>
            <p className="text-xs text-ink-3 mt-2">The total plan balance covers the whole plan. To reactivate, pay the overdue installments and outstanding charges shown above. If an installment was partially paid, only its remaining amount is included.</p>
            {!!a.overdue_installments?.length && <details className="mt-4">
              <summary className="cursor-pointer text-sm font-medium">See overdue installments by month</summary>
              <div className="overflow-x-auto mt-2">
                <table className="w-full text-sm text-left">
                  <caption className="sr-only">Overdue installment computation by month</caption>
                  <thead className="border-b border-ivory-3"><tr>
                    <th scope="col" className="p-2">Due date</th>
                    <th scope="col" className="p-2">Scheduled</th>
                    <th scope="col" className="p-2">Paid</th>
                    <th scope="col" className="p-2">Remaining</th>
                  </tr></thead>
                  <tbody>{a.overdue_installments.map(row => <tr key={row.month_number} className="border-b border-ivory-2">
                    <td className="p-2 whitespace-nowrap">{fmtDate(row.due_date)}</td>
                    <td className="p-2 font-mono">{peso(row.expected_amount)}</td>
                    <td className="p-2 font-mono">{peso(row.paid_amount)}</td>
                    <td className="p-2 font-mono">{peso(row.remaining_amount)}</td>
                  </tr>)}</tbody>
                </table>
              </div>
            </details>}
            <p className="text-xs text-ink-3 mt-3">{t("Your account becomes ACTIVE again once all of these are paid and verified. Partial payments are recorded but the account stays inactive.")}</p>
          </div>}
<div className="card p-6 mt-4" data-testid="monthly-payment-schedule">
  <h2 className="font-display text-2xl mb-2">
    Monthly Payment Schedule
  </h2>

  <p className="text-sm text-ink-3 mb-4">
    See each monthly installment, payment credited, remaining amount,
    and payment status.
  </p>

  {a.payment_schedule?.length ? (
    <div className="overflow-x-auto">
      <table className="w-full text-sm text-left">
        <thead className="border-b border-ivory-3">
          <tr>
            <th className="p-3">Month</th>
            <th className="p-3">Due Date</th>
            <th className="p-3">Monthly Due</th>
            <th className="p-3">Paid</th>
            <th className="p-3">Remaining</th>
            <th className="p-3">Status</th>
          </tr>
        </thead>

        <tbody>
          {a.payment_schedule.map((row) => (
            <tr
              key={row.month_number}
              className="border-b border-ivory-2"
            >
              <td className="p-3">{row.month_number}</td>

              <td className="p-3 whitespace-nowrap">
                {fmtDate(row.due_date)}
              </td>

              <td className="p-3 font-mono">
                {peso(row.expected_amount)}
              </td>

              <td className="p-3 font-mono">
                {peso(row.paid_amount)}
              </td>

              <td className="p-3 font-mono">
                {peso(row.remaining_amount)}
              </td>

              <td className="p-3">
                <span
                  className={`inline-block rounded-full px-2 py-1 text-xs font-medium ${
                    row.status === 'paid'
                      ? 'bg-sage-soft text-sage-2'
                      : row.status === 'overdue' ||
                        row.status === 'partial_overdue'
                      ? 'bg-rust-soft text-rust'
                      : 'bg-brass-soft text-brass-2'
                  }`}
                >
                  {row.status === 'partial_overdue'
                    ? 'Partial / Overdue'
                    : row.status.charAt(0).toUpperCase() +
                      row.status.slice(1)}
                </span>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  ) : (
    <p className="text-sm text-ink-3">
      No monthly payment schedule available.
    </p>
  )}
</div>
        {stats && <div className="mt-4"><Charts charts={stats.charts} /></div>}
        <div className="grid lg:grid-cols-2 gap-4 mt-4">
          <div className="card p-5" data-testid="recent-payments-card">
            <p className="label mb-3">{t("Recent payments")}</p>
            {d.payments.length ? d.payments.map((p, i) => <div key={i} className="flex justify-between py-2 border-b border-ivory-2 last:border-0 text-sm"><span>{fmtDate(p.payment_date)} · {p.method}</span><span className="font-mono">{peso(p.amount)}</span></div>) : <p className="text-sm text-ink-3">{t("No payments yet.")}</p>}
          </div>
          <div className="card p-5" data-testid="ai-drafts-card">
            <p className="label mb-3 flex items-center gap-2"><ClipboardCheck size={14} />{t("My AI requests")}</p>
            {d.ai_drafts.length ? d.ai_drafts.map(x => <div key={x.id} className="py-2 border-b border-ivory-2 last:border-0 text-sm flex justify-between gap-3" data-testid="ai-draft-row">
                <span className="min-w-0 truncate">{x.summary}</span><span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] ${STATUS[x.status]}`}>{x.status === 'proposed' ? 'waiting approval' : x.status}</span>
              </div>) : <p className="text-sm text-ink-3">{t("Ask Samaritan AI to draft a request or reminder.")}</p>}
          </div>
          <div className="card p-5 lg:col-span-2" data-testid="notifications-card">
            <p className="label mb-3 flex items-center gap-2"><Bell size={14} />{t("Notifications")}</p>
            {notes.length ? notes.slice(0, 6).map(n => <div key={n.id} className="py-2 border-b border-ivory-2 last:border-0 text-sm"><span className="font-medium">{n.title}</span> <span className="text-ink-3">— {n.message}</span></div>) : <p className="text-sm text-ink-3">{t("No notifications.")}</p>}
          </div>
        </div>
      </div>
      <aside className="card overflow-hidden flex flex-col h-[80vh] xl:sticky xl:top-10" data-testid="member-chat-dock">
        <div className="bg-ink text-ivory px-5 py-4"><div className="font-display text-lg">Samaritan AI</div><div className="text-[11px] text-ivory/60">{t("Knows your plan \xB7 English or Filipino")}</div></div>
        <ChatPanel key={active} sessionId={active} className="flex-1" onActivity={load} suggestions={['Magkano pa ang balance ko?', 'Bakit may penalty ako?', 'Remind me to pay on the 15th']} greeting={{
        title: 'Ano ang maitutulong ko?',
        body: 'I can check your balance, explain penalties, draft assistance requests, and set payment reminders.'
      }} />
      </aside>
    </div>;
}
