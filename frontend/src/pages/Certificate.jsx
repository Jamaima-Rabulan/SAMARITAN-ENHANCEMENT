import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { QRCodeSVG } from 'qrcode.react';
import { ArrowLeft, Printer } from 'lucide-react';
import { api, apiBlobUrl, fmtDate } from '../lib/api';
export const verifyUrl = token => `${window.location.origin}/verify/${token}`;
export default function Certificate() {
  const {
    memberId
  } = useParams();
  const [c, setC] = useState(null);
  const [err, setErr] = useState('');
  useEffect(() => {
    api(`/members/${memberId}/certificate`).then(setC).catch(e => setErr(e.message));
  }, [memberId]);
  if (err) return <div className="card p-8 max-w-xl" data-testid="certificate-error"><p className="font-display text-2xl">{t("Certificate not available")}</p><p className="text-ink-3 mt-2">{err}</p></div>;
  if (!c) return <p className="text-ink-3">{t("Loading certificate\u2026")}</p>;
  return <div className="max-w-4xl" data-testid="certificate-page">
      <div className="flex justify-between items-center gap-3 print:hidden">
        <button onClick={() => window.history.back()} className="btn-ghost" data-testid="certificate-back"><ArrowLeft size={15} />{t("Back")}</button>
        <button className="btn-ink" onClick={async () => {
        try {
          const url = await apiBlobUrl(`/members/${memberId}/certificate/pdf`);
          const a = document.createElement('a');
          a.href = url;
          a.download = `${c.certificate_no}.pdf`;
          a.click();
          setTimeout(() => URL.revokeObjectURL(url), 5000);
        } catch (e) {
          setErr(e.message);
        }
      }}>{t("Download PDF")}</button>
        <button onClick={() => window.print()} className="btn-ink" data-testid="certificate-print"><Printer size={15} />{t("Print certificate")}</button>
      </div>
      <article className="cert-sheet mt-6 bg-white border-[10px] border-double border-brass/70 rounded-sm p-10 md:p-14 text-center relative" data-testid="certificate-sheet">
        <img src="/samaritan-logo.png" alt="Samaritan logo" className="h-20 w-20 mx-auto rounded-full object-contain" />
        <p className="label mt-4 !tracking-[.3em]">Samaritan Funeral Services</p>
        <h1 className="font-display text-4xl md:text-5xl mt-4">{t("Certificate of Full Payment")}</h1>
        <p className="text-ink-3 mt-6">{t("This certifies that")}</p>
        <p className="font-display text-3xl md:text-4xl mt-2 text-brass-2" data-testid="certificate-name">{c.full_name}</p>
        <p className="text-ink-2 mt-4 max-w-xl mx-auto">{t("has fully paid the")}<b>{c.plan_name}</b>{t("memorial plan (")}{c.duration_months}{t("months) under membership number")}<span className="font-mono">{c.membership_number}</span>, {/branch/i.test(c.branch_name || '') ? c.branch_name : `${c.branch_name} branch`}, and is entitled to the plan's funeral service benefits.</p>
        <div className="flex flex-col md:flex-row items-center justify-between gap-8 mt-10 text-left">
          <div className="text-sm space-y-1">
            <p><span className="text-ink-3">{t("Certificate no.")}</span> <span className="font-mono" data-testid="certificate-number">{c.certificate_no}</span></p>
            <p><span className="text-ink-3">{t("Issued")}</span> {fmtDate(c.issued_at)}</p>
            <p><span className="text-ink-3">{t("Plan start")}</span> {fmtDate(c.start_date)}</p>
          </div>
          <div className="text-center">
            <QRCodeSVG value={verifyUrl(c.token)} size={124} level="M" fgColor="#0E1B2C" data-testid="certificate-qr" />
            <p className="text-[10px] text-ink-3 mt-2">{t("Scan to verify")}</p>
          </div>
        </div>
        <p className="text-[10px] text-ink-3 mt-8 break-all print:hidden">{t("Verify online:")}<Link to={`/verify/${c.token}`} className="underline" data-testid="certificate-verify-link">{verifyUrl(c.token)}</Link></p>
      </article>
    </div>;
}
