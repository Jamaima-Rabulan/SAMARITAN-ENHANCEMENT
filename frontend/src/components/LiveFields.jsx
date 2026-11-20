import { forwardRef, useId, useLayoutEffect, useRef, useState } from 'react';
import { t } from '../lib/i18n';

function messageFor(node, props) {
  if (node.disabled || props['data-live-managed']) return '';
  const value = String(node.value ?? '');
  const label = props.validationLabel || props['aria-label'] || node.labels?.[0]?.querySelector('.label')?.textContent || props.placeholder || 'This field';
  if (node.validity.badInput) return 'Enter a valid value.';
  const empty = node.type === 'checkbox' ? !node.checked : node.type === 'file' ? !node.files?.length : !value.trim();
  if (props.required && empty) return `${label} is required.`;
  if (props.validationError) return props.validationError;
  if (empty) return '';
  if (props.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())) return 'Enter a valid email address.';
  if ((props.type === 'tel' || props.validation === 'phone') && !/^\+?\d{7,15}$/.test(value.replace(/[\s()-]/g, ''))) return 'Enter a valid contact number (7 to 15 digits).';
  if (props.validation === 'image-url' && !/^(https:\/\/[^\s]+|\/(?!\/)[^\s]*)$/i.test(value)) return 'Use an HTTPS photo URL or a local path starting with /.';
  if (props.validation === 'term' && ![36,60,120].includes(Number(value))) return 'Choose a payment term of 36, 60 or 120 months.';
  if (props.minLength && value.length < props.minLength) return `Use at least ${props.minLength} characters.`;
  if (props.maxLength && value.length > props.maxLength) return `Use no more than ${props.maxLength} characters.`;
  if (props.type === 'number') {
    if (!Number.isFinite(Number(value))) return 'Enter a valid number.';
    if (props.min != null && Number(value) < Number(props.min)) return `Enter ${props.min} or more.`;
    if (props.max != null && Number(value) > Number(props.max)) return `Enter ${props.max} or less.`;
    const step = Number(props.step || 1), units = (Number(value) - Number(props.min || 0)) / step;
    if (props.step !== 'any' && Math.abs(units - Math.round(units)) > 0.000001) return step === 1 ? 'Enter a whole number.' : `Use increments of ${step}.`;
  }
  if (['date', 'datetime-local'].includes(props.type)) {
    if (props.max && value > props.max) return `Choose ${props.max} or earlier.`;
    if (props.min && value < props.min) return `Choose ${props.min} or later.`;
  }
  if (node.type === 'file') {
    const file = node.files?.[0];
    if (file && file.size > (props.maxBytes || 5 * 1024 * 1024)) return 'File must be 5 MB or smaller.';
    if (file && props.accept) {
      const accepted = props.accept.split(',').some(rule => {
        rule = rule.trim().toLowerCase();
        return rule.startsWith('.') ? file.name.toLowerCase().endsWith(rule) : rule.endsWith('/*') ? file.type.startsWith(rule.slice(0,-1)) : file.type === rule;
      });
      if (!accepted) return 'Choose a file in one of the supported formats.';
    }
  }
  if (node.validity.badInput) return 'Enter a valid value.';
  if (node.validity.patternMismatch) return props.title || 'Enter the requested format.';
  return '';
}
function managed(tag) {
  return forwardRef(function LiveField({validationLabel, validation, validationError, maxBytes, ...props}, forwarded) {
    const node = useRef(null), [touched,setTouched] = useState(false), [error,setError] = useState(''), id=useId();
    const options={...props,validationLabel,validation,validationError,maxBytes};
    const validate = (show = touched) => {
      if (!node.current) return '';
      const message=messageFor(node.current, options);
      node.current.setCustomValidity(message);
      setError(show ? message : '');
      return message;
    };
    useLayoutEffect(() => { validate(); });
    useLayoutEffect(() => {
      const field=node.current;
      const reveal=()=>{setTouched(true);validate(true);};
      field?.addEventListener('live-validate',reveal);
      return ()=>field?.removeEventListener('live-validate',reveal);
    });
    const Tag=tag;
    return <><Tag {...props} ref={el=>{node.current=el;if(typeof forwarded==='function')forwarded(el);else if(forwarded)forwarded.current=el;}}
      aria-invalid={error ? true : props['aria-invalid']}
      aria-describedby={[props['aria-describedby'],error ? id : ''].filter(Boolean).join(' ') || undefined}
      className={`${props.className || ''} ${error ? '!border-rust' : ''}`}
      onChange={event=>{props.onChange?.(event);setTouched(true);validate(true);}}
      onBlur={event=>{props.onBlur?.(event);setTouched(true);validate(true);}}
      onInvalid={event=>{event.preventDefault();props.onInvalid?.(event);setTouched(true);validate(true);}}/>
      {error && <span id={id} role="status" aria-live="polite" className="block mt-1.5 text-xs text-rust" data-live-error>{t(error)}</span>}
    </>;
  });
}
export const LiveInput=managed('input');
export const LiveSelect=managed('select');
export const LiveTextarea=managed('textarea');
export function LiveForm({onSubmitCapture, children, ...props}) {
  return <form {...props} noValidate onSubmitCapture={event=>{
    const controls=Array.from(event.currentTarget.elements);
    let first;
    for(const control of controls) {
      if(!control.willValidate)continue;
      control.dispatchEvent(new Event('live-validate'));
      if(!control.checkValidity()) first ||= control;
    }
    if(first){event.preventDefault();event.stopPropagation();first.focus();return;}
    onSubmitCapture?.(event);
  }}>{children}</form>;
}
