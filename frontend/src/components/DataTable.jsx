import { t } from "../lib/i18n";
import { useState } from 'react';
import { Printer } from 'lucide-react';
import Pager, { usePaged } from './Pager';
import DetailsDrawer from './DetailsDrawer';
import { printRecords } from '../lib/print';
const cellText = (c, r) => c.text ? c.text(r) : r[c.key];
const interactive = e => e.target.closest('button, a, input, select, label, textarea');

// Paged table: every row opens a details panel; "Print all" prints every row, not just this page.
export default function DataTable({
  testid,
  title,
  subtitle,
  columns,
  rows,
  details,
  empty = 'No records yet.',
  toolbar,
  printLabel,
  rowKey = 'id',
  size: initial = 10
}) {
  const [page, setPage] = useState(1);
  const [size, setSize] = useState(initial);
  const [open, setOpen] = useState(null);
  const {
    pages,
    page: p,
    slice
  } = usePaged(rows, page, size);
  const cur = open && (rows.find(r => r[rowKey] === open[rowKey]) || open);
  const d = cur && (details ? details(cur) : {});
  return <div className="card overflow-hidden" data-testid={testid}>
      <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-ivory-3">
        <div className="flex flex-wrap items-center gap-2 min-w-0">{toolbar}</div>
        <button type="button" title={printLabel ? t('Print all rows in this table') : undefined} className="btn-ghost !py-1.5 !px-3.5 text-xs" onClick={() => printRecords(title, columns, rows, subtitle)} disabled={!rows.length} data-testid={`${testid}-print-all`}>
          <Printer size={14} />{printLabel ? <>{t(printLabel)} <span className="text-ink-3">({rows.length})</span></> : <>{t("Print all (")}{rows.length})</>}
        </button>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full text-sm" data-testid={`${testid}-table`}>
          <thead><tr className="text-left label border-b border-ivory-3">{columns.map(c => <th key={c.key} className={`p-3 font-medium whitespace-nowrap ${c.className || ''}`}>{c.head ?? c.label}</th>)}</tr></thead>
          <tbody>
            {slice.map(r => <tr key={r[rowKey]} tabIndex={0} onKeyDown={e => { if ((e.key === 'Enter' || e.key === ' ') && !interactive(e)) { e.preventDefault(); setOpen(r); } }} onClick={e => !interactive(e) && setOpen(r)} data-testid={`${testid}-row-${r[rowKey]}`} className="border-b border-ivory-2 last:border-0 cursor-pointer hover:bg-ivory/70 transition-colors">
                {columns.map(c => <td key={c.key} className={`p-3 ${c.className || ''}`}>{c.render ? c.render(r) : cellText(c, r) ?? '—'}</td>)}
              </tr>)}
            {!rows.length && <tr><td colSpan={columns.length} className="p-8 text-center text-ink-3" data-testid={`${testid}-empty`}>{t(empty)}</td></tr>}
          </tbody>
        </table>
      </div>
      <Pager page={p} pages={pages} size={size} total={rows.length} setPage={setPage} setSize={setSize} testid={`${testid}-pager`} />
      {cur && <DetailsDrawer title={d.title || cellText(columns[0], cur)} subtitle={d.subtitle} onClose={() => setOpen(null)} testid={`${testid}-details`} fields={d.fields || columns.filter(c => c.label).map(c => [c.label, cellText(c, cur)])}>
          {d.extra}
        </DetailsDrawer>}
    </div>;
}
