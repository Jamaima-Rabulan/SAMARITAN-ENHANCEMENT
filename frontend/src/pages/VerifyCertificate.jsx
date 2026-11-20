import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { BadgeCheck, ShieldAlert } from 'lucide-react';
import { api, fmtDate } from '../lib/api';
import { Brand } from '../components/Layout';
const STATUS_TEXT = {
  fully_paid: 'Fully paid',
  active: 'Active',
  inactive: 'Inactive'
};
export default function VerifyCertificate() {
  const {
    token
  } = useParams();
  const [c, setC] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => {
    api(`/public/certificates/${token}`).then(setC).catch(e => setErr(e.message));
  }, [token]);
  return <div className="min-h-screen grid place-items-center p-5" data-testid="verify-page">
      <div className="w-full max-w-md">
        <Brand />
        <div className="card p-8 mt-6 animate-rise">
          {err && <div data-testid="verify-not-found"><ShieldAlert className="text-rust" size={36} /><p className="font-display text-2xl mt-3">{t("Certificate not found")}</p><p className="text-sm text-ink-3 mt-2">{t("This QR code does not match any Samaritan certificate. Please contact the branch.")}</p></div>}
          {!err && !c && <p className="text-ink-3">{t("Checking certificate\u2026")}</p>}
          {c && <div data-testid="verify-result">
              {c.valid ? <BadgeCheck className="text-sage" size={40} /> : <ShieldAlert className="text-rust" size={40} />}
              <p className={`font-display text-3xl mt-3 ${c.valid ? 'text-sage-2' : 'text-rust'}`} data-testid="verify-validity">{c.valid ? 'Valid certificate' : 'Not valid'}</p>
              <p className="text-sm text-ink-3 mt-1">{c.valid ? 'This plan is fully paid.' : 'This plan is no longer fully paid. Please contact the branch.'}</p>
              <dl className="mt-6 divide-y divide-ivory-2 text-sm">
                {[['Name', c.full_name], [t("Plan"), c.plan_name], ['Membership no.', c.membership_number], [t("Status"), STATUS_TEXT[c.status] || c.status], [t("Branch"), c.branch_name], [t("Certificate no."), c.certificate_no], [t("Issued"), fmtDate(c.issued_at)]].map(([k, v]) => <div key={k} className="flex justify-between gap-4 py-2.5"><dt className="text-ink-3">{k}</dt><dd className="text-right" data-testid={`verify-${k.toLowerCase().replace(/[^a-z]+/g, '-')}`}>{v || '—'}</dd></div>)}
              </dl>
            </div>}
        </div>
        <p className="text-[11px] text-ink-3 mt-4 text-center">{t("Live check from Samaritan Funeral Services records.")}</p>
      </div>
    </div>;
}
