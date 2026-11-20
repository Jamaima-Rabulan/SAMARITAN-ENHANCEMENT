import { t } from "../lib/i18n";
import Modal from './Modal';
const show = v => v === null || v === undefined || v === '' ? '—' : v;
export default function DetailsDrawer({
  title,
  subtitle,
  fields,
  children,
  onClose,
  testid = 'details-drawer'
}) {
  return <Modal onClose={onClose} testid={testid} side>
      <p className="label">{t("Record details")}</p>
      <h2 className="font-display text-3xl mt-1 pr-10" data-testid={`${testid}-title`}>{t(title)}</h2>
      {subtitle && <p className="text-sm text-ink-3 mt-1">{subtitle}</p>}
      <dl className="mt-6 divide-y divide-ivory-2 text-sm" data-testid={`${testid}-fields`}>
        {fields.map(([k, v]) => <div key={k} className="grid grid-cols-[140px_1fr] gap-3 py-2.5"><dt className="text-ink-3">{k}</dt><dd className="break-words">{show(v)}</dd></div>)}
      </dl>
      {children && <div className="mt-6">{children}</div>}
    </Modal>;
}
