import filipino from './translations.json';
export const locale = localStorage.getItem('sam_locale') === 'fil' ? 'fil' : 'en';
document.documentElement.lang = locale;
// Only interface copy is translated. Names, payment values, AI replies and stored records are retained.
export function t(value) {
  if (typeof value !== 'string' || locale !== 'fil') return value;
  const key = value.replace(/\s+/g, ' ').trim();
  return filipino[key] || value;
}
export function setLocale(next) {
  localStorage.setItem('sam_locale', next === 'fil' ? 'fil' : 'en');
  window.location.reload();
}
