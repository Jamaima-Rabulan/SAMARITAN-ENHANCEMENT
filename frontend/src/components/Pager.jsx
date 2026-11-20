import { LiveSelect } from './LiveFields';
import { t } from "../lib/i18n";
import { ChevronLeft, ChevronRight } from 'lucide-react';
export function usePaged(rows, page, size) {
  const pages = Math.max(1, Math.ceil(rows.length / size));
  const p = Math.min(page, pages);
  return {
    pages,
    page: p,
    slice: rows.slice((p - 1) * size, p * size)
  };
}
export default function Pager({
  page,
  pages,
  size,
  total,
  setPage,
  setSize,
  testid = 'pager'
}) {
  if (!total) return null;
  const from = (page - 1) * size + 1;
  return <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-t border-ivory-3 text-xs text-ink-3 print:hidden" data-testid={testid}>
      <span data-testid={`${testid}-info`}>{from}–{Math.min(total, page * size)}{t("of")}{total}</span>
      <div className="flex items-center gap-2">
        <LiveSelect className="rounded-lg border border-ivory-3 bg-white px-2 py-1" value={size} onChange={e => {
        setSize(Number(e.target.value));
        setPage(1);
      }} data-testid={`${testid}-size`} aria-label={t("Rows per page")}>
          {[...new Set([size, 10, 25, 50, 100])].sort((a, b) => a - b).map(n => <option key={n} value={n}>{n} / page</option>)}
        </LiveSelect>
        <button type="button" className="h-8 w-8 grid place-items-center rounded-full border border-ivory-3 bg-white disabled:opacity-40 hover:bg-ivory-2 transition-colors" disabled={page <= 1} onClick={() => setPage(page - 1)} data-testid={`${testid}-prev`} aria-label={t("Previous page")}><ChevronLeft size={15} /></button>
        <span className="font-mono text-ink" data-testid={`${testid}-page`}>{page} / {pages}</span>
        <button type="button" className="h-8 w-8 grid place-items-center rounded-full border border-ivory-3 bg-white disabled:opacity-40 hover:bg-ivory-2 transition-colors" disabled={page >= pages} onClick={() => setPage(page + 1)} data-testid={`${testid}-next`} aria-label={t("Next page")}><ChevronRight size={15} /></button>
      </div>
    </div>;
}
