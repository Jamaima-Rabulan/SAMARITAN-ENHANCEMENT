// Sum hundredths of a percentage point to avoid floating-point total errors.
export function beneficiaryShares(form) {
  let total = 0;
  let error = '';
  for (const n of [1, 2]) {
    if (!String(form[`b${n}.full_name`] || '').trim()) continue;
    const raw = String(form[`b${n}.share_percentage`] ?? '').trim();
    const value = Number(raw);
    if (!/^\d+(\.\d{1,2})?$/.test(raw) || !Number.isFinite(value) || value < 0 || value > 100) error = 'Enter a share between 0% and 100%, with up to two decimal places, for each named beneficiary.';
    else total += Math.round(value * 100);
  }
  return { total: total / 100, error: error || (total === 10000 ? '' : 'Beneficiary shares must total exactly 100%.') };
}
