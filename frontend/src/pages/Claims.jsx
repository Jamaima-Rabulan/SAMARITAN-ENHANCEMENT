import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Eye, FilePlus2 } from 'lucide-react';
import { api, apiBlobUrl, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import DataTable from '../components/DataTable';
import Modal from '../components/Modal';
import ClaimForm from '../components/ClaimForm';
import ClaimActions from '../components/ClaimActions';
const TONE = {
  pending: 'bg-brass-soft text-brass-2',
  under_review: 'bg-ivory-2 text-ink',
  approved: 'bg-sage-soft text-sage-2',
  paid: 'bg-sage text-white',
  rejected: 'bg-rust-soft text-rust'
};
export const CLAIM_LABEL = {
  pending: 'filed',
  under_review: 'reviewed by manager',
  approved: 'approved',
  paid: 'released',
  rejected: 'rejected'
};
const TABS = [['', 'All'], ['pending', 'Filed'], ['under_review', 'Reviewed'], ['approved', 'Approved'], ['paid', 'Released'], ['rejected', 'Rejected']];
const typeName = c => c.assistance_name || {
  death_benefit: 'Death benefit',
  burial_assistance: 'Burial assistance'
}[c.claim_type] || c.claim_type;
export default function Claims() {
  const {
    user
  } = useAuth();
  const [rows, setRows] = useState([]);
  const [tab, setTab] = useState('');
  const [filing, setFiling] = useState(false);
  const [doc, setDoc] = useState(null);
  const load = useCallback(() => {
    api(`/claims${tab ? `?status=${tab}` : ''}`).then(setRows).catch(e => toast.error(e.message));
  }, [tab]);
  useEffect(load, [load]);
  const viewDoc = async c => {
    try {
      setDoc({
        url: await apiBlobUrl(`/claims/${c.id}/document`),
        c
      });
    } catch (e) {
      toast.error(e.message);
    }
  };
  const columns = [{
    key: 'ref',
    label: t("Reference"),
    text: c => c.reference_code || `#${c.id}`,
    render: c => <span className="font-mono text-xs">{c.reference_code || `#${c.id}`}</span>
  }, {
    key: 'member',
    label: t("Member"),
    text: c => `${c.member_name} (${c.membership_number})`,
    render: c => <>{c.member_name}<div className="font-mono text-[11px] text-ink-3">{c.membership_number}</div></>
  }, {
    key: 'type',
    label: t("Type"),
    text: c => `${typeName(c)}${c.deceased_name ? ` — ${c.deceased_name}` : ''}`,
    render: c => <>{typeName(c)}{c.deceased_name && <div className="text-[11px] text-ink-3">{t("for")}{c.deceased_name}</div>}</>
  }, {
    key: 'amount',
    label: t("Requested"),
    text: c => peso(c.amount_requested),
    className: 'font-mono'
  }, {
    key: 'approved',
    label: t("Approved"),
    text: c => c.amount_approved ? peso(c.amount_approved) : '—',
    className: 'font-mono'
  }, {
    key: 'filed',
    label: t("Filed"),
    text: c => fmtDate(c.submitted_at || c.created_at),
    className: 'whitespace-nowrap'
  }, {
    key: 'status',
    label: t("Status"),
    text: c => CLAIM_LABEL[c.status],
    render: c => <span className={`rounded-full px-2 py-0.5 text-[11px] whitespace-nowrap ${TONE[c.status]}`} data-testid={`claim-status-${c.id}`}>{CLAIM_LABEL[c.status]}</span>
  }, {
    key: 'act',
    print: false,
    className: 'text-right whitespace-nowrap',
    render: c => <ClaimActions c={c} role={user.role} onDone={load} compact />
  }];
  const details = c => ({
    title: typeName(c),
    subtitle: `${c.reference_code || `#${c.id}`} · ${c.member_name}`,
    fields: [['Status', CLAIM_LABEL[c.status]], ['Member', `${c.member_name} (${c.membership_number})`], ['Plan', c.plan_name], ['Branch', c.branch_name], ['Deceased', c.deceased_name], ['Date of death', c.date_of_death && fmtDate(c.date_of_death)], ['Requested', peso(c.amount_requested)], ['Approved', c.amount_approved && peso(c.amount_approved)], ['Notes', c.notes], ['Filed by', c.filed_by_name], ['Filed on', fmtDate(c.submitted_at || c.created_at)], ['Reviewed by', c.reviewed_by_name], ['Review note', c.review_note], ['Decided by', c.processed_by_name], ['Decided on', fmtDate(c.processed_at)], ['Admin note', c.admin_notes], ['Rejection reason', c.rejection_reason], ['Released by', c.released_by_name], ['Released on', fmtDate(c.paid_at)]],
    extra: <div className="space-y-4">{!!c.has_document && <button className="btn-ghost" onClick={() => viewDoc(c)} data-testid="claim-details-document"><Eye size={14} />{t("View")}{c.claim_type in {
          death_benefit: 1,
          burial_assistance: 1
        } ? 'death certificate' : 'document'}</button>}
      <ClaimActions c={c} role={user.role} onDone={load} /></div>
  });
  return <div className="max-w-6xl" data-testid="claims-page">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div><p className="label">{t("File \u2192 Manager review \u2192 Admin approval \u2192 Release")}</p>
          <h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Claims & assistance")}</h1></div>
        {['customer', 'agent', 'manager', 'admin', 'superadmin'].includes(user.role) && <button className="btn-ink" onClick={() => setFiling(true)} data-testid="claims-file-button"><FilePlus2 size={16} />{t("File a claim")}</button>}
      </div>
      <div className="mt-8">
        <DataTable testid="claims" title={t("Claims & assistance")} subtitle={`Filter: ${TABS.find(([k]) => k === tab)[1]}`} columns={columns} rows={rows} details={details} empty={t("No claims here.")} toolbar={TABS.map(([k, l]) => <button key={l} onClick={() => setTab(k)} data-testid={`claims-tab-${l.toLowerCase()}`} className={`rounded-full px-4 py-1.5 text-sm transition-colors ${tab === k ? 'bg-ink text-ivory' : 'bg-white border border-ivory-3 hover:bg-ivory-2'}`}>{l}</button>)} />
      </div>
      {filing && <Modal onClose={() => setFiling(false)} testid="claim-form-modal" wide><ClaimForm staff={user.role !== 'customer'} onDone={() => {
        setFiling(false);
        load();
      }} /></Modal>}
      {doc && <Modal onClose={() => setDoc(null)} testid="claim-document-modal" wide>
          <p className="font-medium mb-3 pr-10">{doc.c.reference_code} · {doc.c.member_name}</p>
          <object data={doc.url} className="w-full h-[60vh] rounded-xl bg-ivory" aria-label={t("Claim document")}><img src={doc.url} alt="Claim document" className="max-h-[60vh] mx-auto" /></object>
        </Modal>}
    </div>;
}
