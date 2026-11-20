import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { LiveForm, LiveSelect, LiveTextarea } from '../components/LiveFields';
import Modal from '../components/Modal';
import { api, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';

const statusLabels = {
  pending: 'Pending review',
  reviewed: 'Reviewed · for follow-up',
  declined: 'Declined',
};

export default function PlanUpgrades() {
  const { user } = useAuth();
  const isMember = user.role === 'customer';
  const [params] = useSearchParams();
  const [data, setData] = useState(null);
  const [plans, setPlans] = useState([]);
  const [membershipId, setMembershipId] = useState(params.get('membership') || '');
  const [targetId, setTargetId] = useState('');
  const [reason, setReason] = useState('');
  const [decision, setDecision] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  useEffect(() => {
    let active = true;
    Promise.all([api('/plan-upgrades'), isMember ? api('/public/plans') : []]).then(([result, published]) => {
      if (!active) return;
      setData(result);
      setPlans(published);
    }).catch(err => { if (active) setError(err.message); });
    return () => { active = false; };
  }, [isMember]);

  const memberships = data?.memberships || [];
  const membership = memberships.find(item => String(item.id) === membershipId) || memberships[0];
  const currentRate = Number(membership?.custom_monthly_amount) || Number(membership?.monthly_amount);
  const options = plans.filter(plan => Number(plan.id) !== Number(membership?.plan_id) && Number(plan.monthly_amount) > currentRate);
  const target = options.find(plan => String(plan.id) === targetId);
  const pending = data?.requests.some(request => String(request.member_id) === String(membership?.id) && request.status === 'pending');

  const save = async (path, method, body, success) => {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      await api(path, { method, body });
      setDecision(null);
      setTargetId('');
      setReason('');
      setMessage(success);
      setData(await api('/plan-upgrades'));
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return <div className="max-w-5xl space-y-6">
    <header>
      <h1 className="font-display text-4xl">Plan upgrades</h1>
      <p className="text-ink-3 mt-2">{isMember
        ? 'Request a higher monthly plan and track the administrator’s response.'
        : 'Review requests and explain the next step to the member.'}</p>
      <p className="text-sm text-ink-3 mt-1">The current membership, balance, and payment schedule stay in effect during this request process.</p>
    </header>
    {message && <p role="status" className="text-sage-2">{message}</p>}
    {error && !decision && <p role="alert" className="text-rust">{error}</p>}
    {!data && !error && <p role="status">Loading upgrade requests…</p>}
    {data && isMember && <section className="card p-5">
      <h2 className="font-display text-2xl mb-4">Request a plan upgrade</h2>
      {membership ? <LiveForm className="space-y-4" onSubmit={event => {
        event.preventDefault();
        if (!busy && target && !pending) save('/plan-upgrades', 'POST', {
          member_id: membership.id,
          target_plan_id: target.id,
          reason: reason.trim() || null,
        }, 'Upgrade request submitted for review.');
      }}>
        <label className="block">Current membership
          <LiveSelect className="input" disabled={busy} value={membership.id} onChange={event => {
            setMembershipId(event.target.value);
            setTargetId('');
          }}>
            {memberships.map(item => <option value={item.id} key={item.id}>{item.membership_number} · {item.plan_name}</option>)}
          </LiveSelect>
        </label>
        <p className="text-sm text-ink-3">Current monthly installment {peso(currentRate)}</p>
        {pending ? <p role="status">This membership already has a pending request.</p> : options.length ? <>
          <label className="block">Requested plan
            <LiveSelect className="input" disabled={busy} required value={targetId} onChange={event => setTargetId(event.target.value)}>
              <option value="">Select a higher plan</option>
              {options.map(plan => <option key={plan.id} value={plan.id}>{plan.name} · {peso(plan.monthly_amount)}/mo · {plan.duration_months} months</option>)}
            </LiveSelect>
          </label>
          {Number(target?.is_senior_promo) === 1 && <p className="text-sm text-ink-3">Confirm senior promo eligibility with your branch.</p>}
          <label className="block">Reason (optional)
            <LiveTextarea className="input" disabled={busy} maxLength={1000} value={reason} onChange={event => setReason(event.target.value)} />
          </label>
          <button className="btn-ink" disabled={busy}>{busy ? 'Submitting…' : 'Submit upgrade request'}</button>
        </> : <p>No available plans have a higher monthly installment for this membership.</p>}
      </LiveForm> : <p>An active or fully paid membership is required to request an upgrade.</p>}
    </section>}
    {data && <section className="space-y-3">
      <h2 className="font-display text-2xl">Upgrade requests</h2>
      {!data.requests.length && <p className="text-ink-3">No upgrade requests yet.</p>}
      {data.requests.map(request => <article key={request.id} className="card p-5 space-y-2">
        <div className="flex flex-wrap justify-between gap-2">
          <h3 className="font-medium">{request.current_plan_name} → {request.target_plan_name}</h3>
          <span className="rounded-full bg-ivory-2 px-3 py-1 text-xs">{statusLabels[request.status]}</span>
        </div>
        <p className="text-sm text-ink-3">{request.membership_number}{!isMember && ` · ${request.requester_name}`} · {fmtDate(request.created_at)}</p>
        <p className="text-sm">{peso(request.current_monthly_amount)}/mo → {peso(request.target_monthly_amount)}/mo · {request.target_duration_months} months requested</p>
        {request.reason && <p className="text-sm whitespace-pre-wrap">Member’s reason — {request.reason}</p>}
        {request.review_note && <p className="text-sm whitespace-pre-wrap">Administrator’s response — {request.review_note}</p>}
        {!isMember && request.status === 'pending' && <button type="button" className="btn-ink" onClick={() => {
          setError('');
          setDecision({ id: request.id, status: 'reviewed', review_note: '' });
        }}>Review request</button>}
      </article>)}
    </section>}
    {decision && <Modal title="Review upgrade request" onClose={() => { if (!busy) { setDecision(null); setError(''); } }}>
      <LiveForm className="space-y-4" onSubmit={event => {
        event.preventDefault();
        if (!busy) save(`/plan-upgrades/${decision.id}`, 'PATCH', {
          status: decision.status,
          review_note: decision.review_note.trim(),
        }, 'Review saved. The member was notified.');
      }}>
        {error && <p role="alert" className="text-rust">{error}</p>}
        <label className="block">Review result
          <LiveSelect className="input" value={decision.status} onChange={event => setDecision({ ...decision, status: event.target.value })}>
            <option value="reviewed">Reviewed · for follow-up</option>
            <option value="declined">Decline request</option>
          </LiveSelect>
        </label>
        <label className="block">Response to member
          <LiveTextarea className="input" required maxLength={1000} value={decision.review_note} onChange={event => setDecision({ ...decision, review_note: event.target.value })} />
        </label>
        <button className="btn-ink" disabled={busy}>{busy ? 'Saving…' : 'Save review'}</button>
      </LiveForm>
    </Modal>}
  </div>;
}
