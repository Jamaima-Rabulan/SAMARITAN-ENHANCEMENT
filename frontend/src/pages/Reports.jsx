import { LiveInput, LiveSelect } from '../components/LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { FileSpreadsheet, FileDown, Loader2 } from 'lucide-react';
import { api, apiBlobUrl, fmtDate, peso } from '../lib/api';
import { useAuth } from '../lib/auth';
import { groupColumns, REPORTS } from '../lib/reportDefs';
import { exportReport } from '../lib/excel';
import DataTable from '../components/DataTable';
const TABS = [['collections', 'Collections'], ['remittances', 'Remittances'], ['claims', 'Claims & assistance'], ['members', 'Members & overdue'], ['ai', 'AI Assistant usage']];
const fmt = (v, kind) => kind === 'peso' ? peso(v) : kind === 'date' ? fmtDate(v) : v ?? '—';
const monthRange = m => {
  const [y, mo] = m.split('-').map(Number);
  return [`${m}-01`, new Date(y, mo, 0).toLocaleDateString('en-CA')];
};
const toCols = defs => defs.map(([key, label, kind]) => ({
  key,
  label,
  text: r => fmt(r[key], kind),
  className: kind === 'peso' ? 'font-mono whitespace-nowrap' : kind === 'date' ? 'whitespace-nowrap' : ''
}));
function Filters({
  f,
  setF,
  branches,
  manager
}) {
  const set = (k, v) => setF(x => ({
    ...x,
    [k]: v
  }));
  return <div className="card p-5 flex flex-wrap items-end gap-4" data-testid="report-filters">
      <div className="flex rounded-full bg-ivory-2 p-1 text-sm">
        {[['month', t("Month")], ['range', 'Date range']].map(([k, l]) => <button key={k} type="button" onClick={() => set('mode', k)} data-testid={`report-mode-${k}`} className={`rounded-full px-4 py-1.5 transition-colors ${f.mode === k ? 'bg-ink text-ivory' : 'hover:bg-white'}`}>{l}</button>)}
      </div>
      {f.mode === 'month' ? <label><span className="label">{t("Month")}</span><LiveInput type="month" className="input mt-1.5 !w-48" value={f.month} onChange={e => e.target.value && set('month', e.target.value)} data-testid="report-month-input" /></label> : <>
          <label><span className="label">{t("From")}</span><LiveInput type="date" className="input mt-1.5 !w-44" value={f.from} max={f.to} onChange={e => set('from', e.target.value)} data-testid="report-from-input" /></label>
          <label><span className="label">{t("To")}</span><LiveInput type="date" className="input mt-1.5 !w-44" value={f.to} min={f.from} onChange={e => set('to', e.target.value)} data-testid="report-to-input" /></label>
        </>}
      <label><span className="label">{t("Branch")}</span>
        <LiveSelect className="input mt-1.5 !w-56" value={f.branch} disabled={manager} onChange={e => set('branch', e.target.value)} data-testid="report-branch-select">
          {!manager && <option value="">{t("All branches")}</option>}
          {branches.map(b => <option key={b.id} value={b.id}>{b.name}</option>)}
        </LiveSelect></label>
    </div>;
}
export default function Reports() {
  const {
    user
  } = useAuth();
  const manager = user.role === 'manager';
  const thisMonth = new Date().toLocaleDateString('en-CA').slice(0, 7);
  const [type, setType] = useState('collections');
  const [branches, setBranches] = useState([]);
  const [f, setF] = useState({
    mode: 'month',
    month: thisMonth,
    from: `${thisMonth}-01`,
    to: new Date().toLocaleDateString('en-CA'),
    branch: ''
  });
  const [data, setData] = useState(null);
  const [busy, setBusy] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [from, to] = f.mode === 'month' ? monthRange(f.month) : [f.from, f.to];
  useEffect(() => {
    api('/reports/branches').then(b => {
      setBranches(b);
      if (manager && b[0]) setF(x => ({
        ...x,
        branch: String(b[0].id)
      }));
    });
  }, [manager]);
  const load = useCallback(() => {
    if (!from || !to) return;
    setBusy(true);
    api(`/reports/${type}?from=${from}&to=${to}${f.branch ? `&branch_id=${f.branch}` : ''}`).then(setData).catch(e => {
      toast.error(e.message);
      setData(null);
    }).finally(() => setBusy(false));
  }, [type, from, to, f.branch]);
  useEffect(load, [load]);
  const download = async () => {
    setExporting(true);
    try {
      await exportReport(type, data);
      toast.success('Excel file downloaded.');
    } catch (e) {
      toast.error(`Export failed: ${e.message}`);
    } finally {
      setExporting(false);
    }
  };
  const def = REPORTS[type];
  const subtitle = data ? `${data.branch} · ${fmtDate(data.from)} – ${fmtDate(data.to)}` : '';
  return <div className="max-w-6xl" data-testid="reports-page">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div><p className="label">{manager ? 'My branch' : t("All branches")}</p><h1 className="font-display text-4xl sm:text-5xl mt-2">{t("Reports")}</h1></div>
        <div className="flex flex-wrap items-center gap-2 sm:ml-auto" role="group" aria-label="Report downloads">
        <button type="button" className="btn-ghost" disabled={!data || busy} onClick={async () => {
        try {
          const url = await apiBlobUrl(`/reports/${type}/pdf?from=${from}&to=${to}${f.branch ? `&branch_id=${f.branch}` : ''}`);
          const a = document.createElement('a');
          a.href = url;
          a.download = `Samaritan_${type}.pdf`;
          a.click();
          setTimeout(() => URL.revokeObjectURL(url), 5000);
        } catch (e) {
          toast.error(e.message);
        }
      }}><FileDown size={16} aria-hidden="true"/>{t("Download PDF")}</button>
        <button className="btn-ink" onClick={download} disabled={!data || busy || exporting} data-testid="report-export-excel">
          {exporting ? <Loader2 size={16} className="animate-spin" /> : <FileSpreadsheet size={16} />}{t("Export to Excel")}</button>
        </div>
      </div>
      <div className="flex flex-wrap gap-2 mt-8 mb-4" data-testid="report-tabs">
        {TABS.map(([k, l]) => <button key={k} onClick={() => setType(k)} data-testid={`report-tab-${k}`} className={`rounded-full px-4 py-1.5 text-sm transition-colors ${type === k ? 'bg-ink text-ivory' : 'bg-white border border-ivory-3 hover:bg-ivory-2'}`}>{l}</button>)}
      </div>
      <Filters f={f} setF={setF} branches={branches} manager={manager} />
      {busy && !data && <p className="text-ink-3 mt-6">{t("Loading report\u2026")}</p>}
      {data && data.type === type && <div className={`mt-6 space-y-8 transition-opacity ${busy ? 'opacity-50' : ''}`} data-testid="report-body">
          <p className="text-sm text-ink-3" data-testid="report-subtitle">{def.title} · {subtitle}{data.note && <><br />{data.note}</>}</p>
          <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            {data.cards.map(([label, value, kind], i) => <div key={label} className="card p-5 animate-rise" style={{
          animationDelay: `${i * 60}ms`
        }} data-testid={`report-card-${i}`}>
                <p className="label">{t(label)}</p><p className="font-mono text-2xl mt-2">{kind === 'peso' ? peso(value) : value}</p>
              </div>)}
          </div>
          <div className="grid lg:grid-cols-2 gap-6">
            {data.groups.map(g => <div key={g.title} className={data.groups.length === 1 ? 'lg:col-span-2' : ''}>
                <h2 className="font-display text-2xl mb-3">{g.title}</h2>
                <DataTable printLabel="Print table" testid={`report-group-${g.key.replace(/_/g, '-')}`} title={`${def.title} — ${g.title}`} subtitle={subtitle} rowKey={g.key} rows={g.rows} columns={toCols(groupColumns(type, g.key))} size={5} empty={t("Nothing in this period.")} />
              </div>)}
          </div>
          <div>
            <h2 className="font-display text-2xl mb-3">{t("All records")}</h2>
            <DataTable printLabel="Print table" testid="report-details" title={def.title} subtitle={subtitle} rows={data.rows} columns={toCols(def.detail)} empty={t("No records in this period.")} details={r => ({
          title: r[def.titleKey],
          subtitle: [r.member, r.branch].filter(Boolean).join(' · ')
        })} />
          </div>
        </div>}
    </div>;
}
