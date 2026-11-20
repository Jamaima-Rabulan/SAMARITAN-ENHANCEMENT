const PH = /^(\+?63|0)?9\d{9}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
export const isContact = (v) => EMAIL.test(v.trim()) || PH.test(v.replace(/[\s-()]/g, ''));

// Each rule returns an error string or ''.
export const R = {
  required: (label) => (v) => (String(v ?? '').trim() ? '' : `${label} is required.`),
  contact: (optional) => (v) => (!v?.trim() ? (optional ? '' : 'Email or phone number is required.') : isContact(v) ? '' : 'Enter a valid PH mobile number (09XXXXXXXXX) or email.'),
  phone: (v) => (!v?.trim() || PH.test(v.replace(/[\s-()]/g, '')) ? '' : 'Enter a valid PH mobile number (09XXXXXXXXX).'),
  minLen: (n, label) => (v) => (!v || v.length >= n ? '' : `${label} must be at least ${n} characters.`),
  past: (v) => (!v || new Date(v) < new Date(new Date().toDateString()) ? '' : 'Date of birth must be in the past.'),
  range: (min, max, label) => (v) => (v === '' || v == null || (Number(v) >= min && Number(v) <= max) ? '' : `${label} must be between ${min} and ${max}.`),
  money: (v) => (Number(v) >= 1 ? '' : 'Amount must be at least ₱1.'),
  file: (f) => (!f ? 'Please attach your proof of payment.' : /\.(jpe?g|png|webp|pdf)$/i.test(f.name) && f.size <= 5 * 1024 * 1024 ? '' : 'File must be JPG, PNG, WEBP or PDF, up to 5 MB.'),
};

export const firstError = (rules, values) => {
  const errs = {};
  Object.entries(rules).forEach(([k, fns]) => { const e = [].concat(fns).map((fn) => fn(values[k], values)).find(Boolean); if (e) errs[k] = e; });
  return errs;
};
