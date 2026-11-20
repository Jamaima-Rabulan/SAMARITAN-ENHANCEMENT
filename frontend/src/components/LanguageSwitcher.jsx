import { LiveSelect } from './LiveFields';
import { locale, setLocale } from '../lib/i18n';
export default function LanguageSwitcher() {
  return <label className="print:hidden fixed right-3 top-2 z-50 rounded-lg border bg-white text-slate-900 px-2 py-1 text-xs shadow-sm">
    <span className="sr-only">Language / Wika</span>
    <LiveSelect aria-label="Language / Wika" value={locale} onChange={e => setLocale(e.target.value)}>
      <option value="en">English</option><option value="fil">Filipino</option>
    </LiveSelect>
  </label>;
}
