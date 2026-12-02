const validDate = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '') && !Number.isNaN(Date.parse(value + 'T12:00:00Z')) && new Date(value + 'T12:00:00Z').toISOString().slice(0, 10) === value
export function isValidPeriod(f) {
  if (f.period === 'all') return true
  if (f.period === 'day') return validDate(f.day)
  if (f.period === 'month') return /^\d{4}-(0[1-9]|1[0-2])$/.test(f.month || '')
  if (f.period === 'year') return /^[1-9]\d{3}$/.test(f.year || '')
  return f.period === 'range' && validDate(f.from) && validDate(f.to) && f.from <= f.to
}
export function matchesPeriod(date, f) {
  if (!isValidPeriod(f)) return false
  if (f.period === 'all') return true
  const value = String(date || '').slice(0, 10)
  if (!validDate(value)) return false
  if (f.period === 'day') return value === f.day
  if (f.period === 'month') return value.startsWith(f.month)
  if (f.period === 'year') return value.startsWith(f.year + '-')
  return value >= f.from && value <= f.to
}
const escapeHtml = value => String(value ?? '—').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char])
export function reportHtml({ title, filters, columns, rows, note = '' }) {
  const generated = new Intl.DateTimeFormat('es-BO', { timeZone: 'America/La_Paz', dateStyle: 'short', timeStyle: 'short' }).format(new Date())
  const cells = row => columns.map(col => {
    const value = typeof col.field === 'function' ? col.field(row) : row[col.field]
    return '<td>' + escapeHtml(col.format ? col.format(value, row) : value) + '</td>'
  }).join('')
  return '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>' + escapeHtml(title) + '</title><style>@page{size:A4 landscape;margin:12mm}body{font:11px Arial,sans-serif;color:#111}h1{font-size:20px}h2{font-size:16px}table{border-collapse:collapse;width:100%;table-layout:auto}th,td{border:1px solid #bbb;padding:5px;text-align:left;overflow-wrap:anywhere}th{background:#eee}thead{display:table-header-group}tr{break-inside:avoid}p{line-height:1.5}</style></head><body><h1>Transportes Merida</h1><h2>' + escapeHtml(title) + '</h2><p>' + filters.map(escapeHtml).join(' · ') + '</p><p>Emitido: ' + escapeHtml(generated) + ' (Bolivia) · Registros: ' + rows.length + '</p><table><thead><tr>' + columns.map(col => '<th>' + escapeHtml(col.label) + '</th>').join('') + '</tr></thead><tbody>' + (rows.length ? rows.map(row => '<tr>' + cells(row) + '</tr>').join('') : '<tr><td colspan="' + columns.length + '">No hay registros para estos filtros.</td></tr>') + '</tbody></table><p>' + escapeHtml(note) + '</p></body></html>'
}
export function printTableReport(report) {
  const frame = document.createElement('iframe')
  frame.title = 'Impresión de reporte'
  frame.setAttribute('aria-hidden', 'true')
  frame.style.cssText = 'position:fixed;width:1px;height:1px;bottom:0;left:0;border:0;'
  let cleanupTimer
  const cleanup = () => { clearTimeout(cleanupTimer); frame.remove() }
  frame.onload = () => {
    const target = frame.contentWindow
    target.addEventListener('afterprint', cleanup, { once: true })
    cleanupTimer = setTimeout(cleanup, 300000)
    try { target.focus(); target.print() } catch { cleanup() }
  }
  frame.srcdoc = reportHtml(report)
  document.body.appendChild(frame)
}
