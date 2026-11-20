import { LiveInput } from './LiveFields';
import { forwardRef, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';
import { t } from '../lib/i18n';
const PasswordInput = forwardRef(function PasswordInput({ className = 'input', ...props }, ref) {
  const [visible, setVisible] = useState(false);
  const classes = className.split(/\s+/);
  const margins = classes.filter(c => /^m[trblxy]?-/.test(c));
  const inputClasses = classes.filter(c => !/^m[trblxy]?-/.test(c));
  return <div className={`relative ${margins.join(' ')}`}>
    <LiveInput {...props} ref={ref} type={visible ? 'text' : 'password'} className={`${inputClasses.join(' ')} !pr-12`} />
    <button type="button" className="absolute right-2 top-1.5 rounded-lg p-2 text-ink-3 hover:text-ink" aria-label={t(visible ? 'Hide password' : 'Show password')} title={t(visible ? 'Hide password' : 'Show password')} aria-pressed={visible} onClick={() => setVisible(v => !v)} data-testid={props['data-testid'] ? `${props['data-testid']}-visibility` : undefined}>
      {visible ? <EyeOff size={18} aria-hidden="true"/> : <Eye size={18} aria-hidden="true"/>}
    </button>
  </div>;
});
export default PasswordInput;
export function TextInput(props) { return props.type === 'password' ? <PasswordInput {...props}/> : <LiveInput {...props}/>; }
