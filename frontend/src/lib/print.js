const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

// Prints every record (not just the visible page) in a clean report via a hidden iframe.
export function printRecords(title, columns, rows, subtitle = '') {
  const cols = columns.filter((c) => c.print !== false && c.label);
  const head = cols.map((c) => `<th>${esc(c.label)}</th>`).join('');
  const body = rows.map((r, i) => `<tr><td>${i + 1}</td>${cols.map((c) => `<td>${esc(c.text ? c.text(r) : r[c.key])}</td>`).join('')}</tr>`).join('');
  const html = `<!doctype html><html><head><title>${esc(title)}</title><style>
    body{font-family:Georgia,serif;color:#0E1B2C;margin:28px} h1{font-size:20px;margin:0} p{margin:4px 0;font-size:11px;color:#33445C}
    table{width:100%;border-collapse:collapse;margin-top:16px;font-size:10.5px} th,td{border:1px solid #CFC6B4;padding:5px 6px;text-align:left;vertical-align:top}
    th{background:#F3EEE4;text-transform:uppercase;letter-spacing:.06em;font-size:9px} tr:nth-child(even) td{background:#FBF9F4}
    </style></head><body><h1>Samaritan Funeral Services — ${esc(title)}</h1><p>${esc(subtitle)}</p>
    <p>Printed ${esc(new Date().toLocaleString('en-PH'))} · ${rows.length} record(s)</p>
    <table><thead><tr><th>#</th>${head}</tr></thead><tbody>${body || `<tr><td colspan="${cols.length + 1}">No records.</td></tr>`}</tbody></table></body></html>`;
  const f = document.createElement('iframe');
  f.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
  f.setAttribute('data-testid', 'print-frame');
  document.body.appendChild(f);
  f.contentDocument.open(); f.contentDocument.write(html); f.contentDocument.close();
  setTimeout(() => { f.contentWindow.focus(); f.contentWindow.print(); setTimeout(() => f.remove(), 60000); }, 250);
}
