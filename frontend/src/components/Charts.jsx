import { t } from "../lib/i18n";
import { peso } from '../lib/api';
const fmt = (v, kind) => kind === 'peso' ? peso(v) : Number(v).toLocaleString('en-PH');
export function StatCards({
  cards
}) {
  return <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4" data-testid="stat-cards">
      {cards.map(([label, value, kind], i) => <div key={label} className="card p-5 animate-rise" style={{
      animationDelay: `${i * 50}ms`
    }} data-testid={`stat-card-${label.toLowerCase().replace(/[^a-z]+/g, '-')}`}>
          <p className="label">{t(label)}</p>
          <p className="font-mono text-2xl mt-3">{fmt(value, kind)}</p>
        </div>)}
    </div>;
}
export function BarChart({
  title,
  kind,
  data
}) {
  const max = Math.max(1, ...data.map(d => Number(d.value)));
  const total = data.reduce((s, d) => s + Number(d.value), 0);
  return <div className="card p-5" data-testid={`chart-${title.toLowerCase().replace(/[^a-z]+/g, '-').slice(0, 40)}`}>
      <div className="flex justify-between items-baseline gap-3"><p className="font-display text-lg">{t(title)}</p><p className="text-xs text-ink-3 font-mono">{t("Total")}{fmt(total, kind)}</p></div>
      <div className="mt-5 flex items-end gap-1.5 h-40">
        {data.map(d => <div key={d.label} className="flex-1 min-w-0 flex flex-col items-center gap-1 group">
            <span className="text-[10px] font-mono text-ink-3 opacity-0 group-hover:opacity-100 transition-opacity">{fmt(d.value, kind)}</span>
            <div className="w-full rounded-t-md bg-brass/80 group-hover:bg-sage transition-colors" style={{
          height: `${Math.max(2, Number(d.value) / max * 120)}px`
        }} />
            <span className="text-[10px] text-ink-3 truncate w-full text-center" title={d.label}>{d.label}</span>
          </div>)}
        {!data.length && <p className="text-sm text-ink-3">{t("No data yet.")}</p>}
      </div>
    </div>;
}
export function Charts({
  charts
}) {
  return <div className="grid lg:grid-cols-2 gap-4">{charts.map(([t, k, d]) => <BarChart key={t} title={t} kind={k} data={d} />)}</div>;
}
