import { useEffect, useId, useRef } from 'react';
import { X } from 'lucide-react';
import { t } from '../lib/i18n';
export default function Modal({onClose, children, testid, title, wide = false, side = false}) {
  const dialog = useRef(null), close = useRef(onClose), heading = useId();
  useEffect(() => { close.current = onClose; }, [onClose]);
  useEffect(() => {
    const previous = document.activeElement, overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const focusable = () => Array.from(dialog.current?.querySelectorAll('button:not([disabled]),a[href],input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]') || []);
    focusable()[0]?.focus();
    const onKey = event => {
      if (event.key === 'Escape') close.current();
      if (event.key !== 'Tab') return;
      const nodes = focusable(), first = nodes[0], last = nodes[nodes.length - 1];
      if (!first) { event.preventDefault(); return; }
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    };
    window.addEventListener('keydown', onKey);
    return () => { window.removeEventListener('keydown', onKey); document.body.style.overflow = overflow; if (previous?.isConnected) previous.focus(); };
  }, []);
  return <div className={`fixed inset-0 z-50 bg-ink/50 flex p-4 animate-fade ${side ? 'justify-end !p-0' : 'items-center justify-center'}`} onClick={event => { if(event.target === event.currentTarget) onClose(); }} data-testid={testid}>
    <div ref={dialog} role="dialog" aria-modal="true" aria-labelledby={heading} className={`relative bg-white shadow-2xl overflow-y-auto ${side ? 'h-full w-full max-w-lg p-6 md:p-8 animate-slide' : `rounded-2xl p-6 md:p-8 w-full max-h-[90vh] animate-rise ${wide ? 'max-w-3xl' : 'max-w-md'}`}`}>
      <h2 id={heading} className="font-display text-2xl mb-5 pr-10">{t(title || 'Record details')}</h2>
      <button type="button" onClick={onClose} aria-label={t('Close')} data-testid={testid ? `${testid}-close` : undefined} className="absolute right-4 top-4 h-9 w-9 grid place-items-center rounded-full hover:bg-ivory-2 text-ink-3 print:hidden"><X size={18}/></button>
      {children}
    </div>
  </div>;
}
