import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
const source = readFileSync('frontend/src/services/report-print.js', 'utf8')
const { matchesPeriod, isValidPeriod, reportHtml } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'))
assert.ok(matchesPeriod('2026-12-01', { period: 'day', day: '2026-12-01' }))
assert.ok(!matchesPeriod('2026-12-02', { period: 'day', day: '2026-12-01' }))
assert.ok(matchesPeriod('2026-12-31', { period: 'month', month: '2026-12' }))
assert.ok(!matchesPeriod('2025-12-31', { period: 'year', year: '2026' }))
const range = { period: 'range', from: '2026-11-30', to: '2026-12-01' }
assert.ok(matchesPeriod(range.from, range))
assert.ok(matchesPeriod(range.to, range))
assert.ok(!matchesPeriod('2026-12-02', range))
assert.ok(!isValidPeriod({ ...range, to: '2026-11-01' }))
assert.ok(!isValidPeriod({ period: 'day', day: '2026-02-30' }))
assert.ok(!matchesPeriod(null, { period: 'year', year: '2026' }))
const report = { title: '<script>alert(1)</script>', filters: ['Cliente <A>'], columns: [{ label: 'Importe', field: row => row.value, format: value => 'Bs ' + value }], rows: Array.from({ length: 40 }, (_, value) => ({ value })) }
const html = reportHtml(report)
assert.ok(html.includes('Bs 39'), 'Includes every row beyond screen pagination')
assert.ok(html.includes('Cliente &lt;A&gt;'))
assert.ok(!html.includes('<script>'))
assert.ok(reportHtml({ ...report, rows: [] }).includes('No hay registros'))
console.log('Report checks passed: date periods, inclusive ranges, full rows, formatting and escaped content.')
