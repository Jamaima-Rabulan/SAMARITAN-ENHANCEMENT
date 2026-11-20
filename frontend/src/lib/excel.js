import { groupColumns, REPORTS } from './reportDefs';

const PESO = '"₱"#,##0.00';
const HEAD = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0E1B2C' } };
const toCell = (v, kind) => {
  if (v === null || v === undefined || v === '') return '';
  if (kind === 'peso' || kind === 'count') return Number(v);
  if (kind === 'date') return new Date(String(v).replace(' ', 'T'));
  return String(v);
};

function table(ws, cols, rows, startRow) {
  const head = ws.getRow(startRow);
  cols.forEach(([, label], i) => { const c = head.getCell(i + 1); c.value = label; c.font = { bold: true, color: { argb: 'FFF3EEE4' } }; c.fill = HEAD; });
  rows.forEach((r, ri) => {
    const row = ws.getRow(startRow + 1 + ri);
    cols.forEach(([k, , kind], i) => {
      const c = row.getCell(i + 1);
      c.value = toCell(r[k], kind);
      if (kind === 'peso') c.numFmt = PESO;
      if (kind === 'date') c.numFmt = 'mmm d, yyyy';
    });
  });
  return startRow + rows.length + 2;
}

// Summary sheet (cards + group tables) and a Details sheet with every record.
export async function exportReport(type, data) {
  const { default: ExcelJS } = await import('exceljs');
  const def = REPORTS[type];
  const wb = new ExcelJS.Workbook();
  wb.creator = 'Samaritan Funeral Services';
  const sum = wb.addWorksheet('Summary');
  sum.getCell('A1').value = `Samaritan Funeral Services — ${def.title}`;
  sum.getCell('A1').font = { bold: true, size: 14 };
  sum.getCell('A2').value = `Branch: ${data.branch} · Period: ${data.from} to ${data.to} · Generated ${new Date().toLocaleString('en-PH')}`;
  if (data.note) sum.getCell('A3').value = data.note;
  let r = 5;
  data.cards.forEach(([label, value, kind]) => {
    sum.getCell(r, 1).value = label; sum.getCell(r, 1).font = { bold: true };
    const c = sum.getCell(r, 2); c.value = Number(value); if (kind === 'peso') c.numFmt = PESO;
    r += 1;
  });
  r += 1;
  data.groups.forEach((g) => {
    sum.getCell(r, 1).value = g.title; sum.getCell(r, 1).font = { bold: true, size: 12 };
    r = table(sum, groupColumns(type, g.key), g.rows, r + 1);
  });
  sum.columns.forEach((c, i) => { c.width = i === 0 ? 34 : 18; });

  const det = wb.addWorksheet('Details');
  table(det, def.detail, data.rows, 1);
  det.columns.forEach((c) => { c.width = 18; });
  det.views = [{ state: 'frozen', ySplit: 1 }];
  det.autoFilter = { from: { row: 1, column: 1 }, to: { row: 1, column: def.detail.length } };

  const buf = await wb.xlsx.writeBuffer();
  const url = URL.createObjectURL(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
  const a = document.createElement('a');
  a.href = url;
  a.download = `Samaritan_${type}_${data.branch.replace(/\s+/g, '_')}_${data.from}_to_${data.to}.xlsx`;
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 5000);
}
