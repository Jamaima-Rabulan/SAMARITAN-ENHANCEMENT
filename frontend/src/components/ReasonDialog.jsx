import { LiveTextarea, LiveForm } from './LiveFields';
import { t } from "../lib/i18n";
import { useCallback, useRef, useState } from 'react';
import Modal from './Modal';
import { FieldError } from './EnrollFields';

// ask(title) opens an in-app dialog and resolves with the typed reason, or null if cancelled.
export function useReasonDialog() {
  const [state, setState] = useState(null);
  const [text, setText] = useState('');
  const [err, setErr] = useState('');
  const resolver = useRef(null);
  const ask = useCallback((title, placeholder = '') => new Promise(resolve => {
    resolver.current = resolve;
    setText('');
    setErr('');
    setState({
      title,
      placeholder
    });
  }), []);
  const close = v => {
    resolver.current?.(v);
    setState(null);
  };
  const submit = e => {
    e.preventDefault();
    if (text.trim().length < 3) return setErr('Please give a reason (at least 3 characters).');
    return close(text.trim());
  };
  const dialog = state && <Modal onClose={() => close(null)} testid="reason-dialog">
      <LiveForm onSubmit={submit}>
        <p className="label">{t("Reason required")}</p>
        <p className="font-display text-2xl mt-1 pr-8">{state.title}</p>
        <LiveTextarea required minLength={3} validationLabel="Reason" autoFocus rows={4} className={`input mt-4 ${err ? '!border-rust' : ''}`} value={text} maxLength={500} placeholder={state.placeholder || 'Explain why so the person can fix it.'} onChange={e => {
        setText(e.target.value);
        setErr('');
      }} data-testid="reason-dialog-input" aria-label={state.placeholder || 'Explain why so the person can fix it.'} />
        <FieldError msg={err} testid="reason-dialog-error" />
        <div className="flex justify-end gap-2 mt-5">
          <button type="button" className="btn-ghost" onClick={() => close(null)} data-testid="reason-dialog-cancel">{t("Cancel")}</button>
          <button className="btn-rust" data-testid="reason-dialog-submit">{t("Reject")}</button>
        </div>
      </LiveForm>
    </Modal>;
  return [ask, dialog];
}
